<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Db\Sql\Contract\ConnectionInterface;
use Vasoft\Joke\Db\Sql\Exceptions\TransactionException;

/**
 * Выполняет транзакции и запросы для регистрации, решений участника и публикаций.
 */
final readonly class LegalRepository
{
    /**
     * Сохраняет общее соединение для операций сервиса.
     *
     * @param ConnectionInterface $db соединение с базой данных
     */
    public function __construct(public ConnectionInterface $db) {}

    /**
     * Выполняет операцию в отдельной транзакции. При ошибке транзакции сбрасывает соединение.
     *
     * @param callable $work операция внутри транзакции
     *
     * @return mixed результат операции
     *
     * @throws \LogicException вызов внутри уже открытой транзакции
     */
    public function atomic(callable $work): mixed
    {
        if (0 !== $this->db->transactionLevel) {
            throw new \LogicException('nested_transaction');
        }

        try {
            return $this->db->transaction($work);
        } catch (TransactionException $e) {
            // После обрыва при COMMIT повторять запись вслепую нельзя.
            $this->db->disconnect();

            throw $e;
        }
    }

    /**
     * При потере ответа на фиксацию транзакции сверяет завершённую операцию с журналом без повторной записи.
     *
     * @param FormKey|PublicationKey $form ключ решения или публикации для сверки с журналом
     * @param callable               $work операция внутри транзакции
     *
     * @return mixed результат операции после подтверждения записи
     */
    public function decision(FormKey|PublicationKey $form, callable $work): mixed
    {
        $completed = false;
        $result = null;

        try {
            return $this->atomic(static function () use ($work, &$completed, &$result) {
                $result = $work();
                $completed = true;

                return $result;
            });
        } catch (TransactionException $e) {
            if (!$completed) {
                throw $e;
            }
            // Клиент может подобрать ключ публикации, совпадающий с ключом другой операции.
            $found = $form instanceof PublicationKey
                ? $this->db->query(
                    'SELECT id FROM forum_publication_event WHERE request_key=UNHEX(:key) AND id=:id',
                    ['key' => $form->key, 'id' => $result['event_id']],
                )->fetch()
                : $this->db->query(
                    str_starts_with($form->purpose, 'withdrawal:') || str_starts_with($form->purpose, 'closure:')
                        ? 'SELECT id FROM legal_agreement WHERE end_request_key=UNHEX(:key) LIMIT 1'
                        : 'SELECT id FROM legal_agreement WHERE request_key=UNHEX(:key) LIMIT 1',
                    ['key' => $form->key],
                )->fetch();
            if ($found) {
                return $result;
            }

            throw $e;
        }
    }

    /**
     * Возвращает первую строку обязательной выборки.
     *
     * @param string                        $sql    запрос с именованными параметрами
     * @param array<string,null|int|string> $params значения параметров запроса
     *
     * @return array<string,mixed> поля найденной записи
     *
     * @throws \DomainException запись отсутствует
     */
    public function row(string $sql, array $params = []): array
    {
        return $this->db->query($sql, $params)->fetch() ?: throw new \DomainException('unavailable');
    }

    /**
     * Выполняет запрос, который должен изменить ровно одну строку.
     *
     * @param string                        $sql    запрос с именованными параметрами
     * @param array<string,null|int|string> $params значения параметров запроса
     *
     * @throws \RuntimeException число изменённых строк отличается от единицы
     */
    public function write(string $sql, array $params): void
    {
        if (1 !== $this->db->execute($sql, $params)) {
            throw new \RuntimeException('write_failed');
        }
    }

    /**
     * Добавляет одну запись и получает присвоенный ей идентификатор.
     *
     * @param string                        $sql    запрос с именованными параметрами
     * @param array<string,null|int|string> $params значения параметров запроса
     *
     * @return int идентификатор новой записи
     *
     * @throws \RuntimeException запись не добавлена или идентификатор не получен
     */
    public function insert(string $sql, array $params): int
    {
        $this->write($sql, $params);
        $id = (int) $this->db->getLastInsertId();

        return $id > 0 ? $id : throw new \RuntimeException('missing_id');
    }

    /**
     * Блокирует аккаунт и профиль в транзакции без проверки полномочий вызывающего.
     *
     * @param int $id идентификатор пользователя
     *
     * @return array<string,mixed> данные аккаунта, ключи истории и признак отсутствия обеих блокировок
     *
     * @throws \DomainException профиль отсутствует
     */
    public function lockAccount(int $id): array
    {
        return $this->row(
            <<<'SQL'
                    SELECT u.id,u.password,u.auth_version,u.confirmed,u.closed_at,u.actor_kind,u.subject_key,f.author_key,
                           (u.blocked_to IS NULL OR u.blocked_to<NOW())
                           AND (f.blocked_to IS NULL OR f.blocked_to<NOW()) AS unblocked
                    FROM user u JOIN forum_user f ON f.user_id=u.id WHERE u.id=:id FOR UPDATE
                SQL,
            compact('id'),
        );
    }

    /**
     * Блокирует аккаунт текущего участника и сверяет версию авторизации.
     *
     * @param Actor $actor участник с версией авторизации на момент входа
     *
     * @return array<string,mixed> данные аккаунта и профиля участника
     *
     * @throws \DomainException профиль отсутствует или доступ утрачен
     */
    public function account(Actor $actor): array
    {
        $account = $this->lockAccount($actor->id);
        if ((int) $account['auth_version'] !== $actor->version
            || !$account['confirmed'] || null !== $account['closed_at'] || 'self' !== $account['actor_kind']) {
            throw new \DomainException('forbidden');
        }

        return $account;
    }

    /**
     * Выполняет действие в транзакции после проверки участника и действующих решений.
     *
     * @param Actor    $actor участник с версией авторизации на момент входа
     * @param callable $work  операция внутри транзакции
     *
     * @return mixed результат действия или false при отсутствии допуска к форуму
     *
     * @throws \DomainException профиль отсутствует, аккаунт недоступен или версия авторизации устарела
     */
    public function eligible(Actor $actor, callable $work): mixed
    {
        return $this->atomic(function () use ($actor, $work) {
            // Сохраняем порядок блокировок при публикации и обновлении решений — выпуск, аккаунт, решения.
            if (!$this->db->query('SELECT id FROM legal_release WHERE is_current=1 LOCK IN SHARE MODE')->fetch()) {
                return false;
            }
            $this->account($actor);
            if (!$this->db->query('SELECT id FROM v_forum_eligible_user WHERE id=:id LOCK IN SHARE MODE', ['id' => $actor->id])->fetch()) {
                return false;
            }

            return $work();
        });
    }
}

<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Contract\Mail\TransportInterface;
use Vasoft\Joke\Forum\Auth\PasswordHasher;
use Vasoft\Joke\Mail\Address;
use Vasoft\Joke\Mail\Email;

/**
 * Управляет очередью регистрационных писем и активацией аккаунта по одноразовой ссылке.
 */
final readonly class DeliveryService
{
    /**
     * Задаёт адрес сайта и ограничения на отправку ссылок.
     *
     * @param LegalRepository $repo        соединение и операции с данными в транзакции
     * @param PasswordHasher  $hasher      сервис хеширования и проверки паролей
     * @param string          $origin      адрес сайта без пути, HTTP и порт допустимы только для localhost
     * @param int             $minutes     срок действия ссылки в минутах
     * @param int             $maxAttempts предельное число попыток отправки
     *
     * @throws \InvalidArgumentException неверный адрес сайта или неположительный лимит
     */
    public function __construct(
        private LegalRepository $repo,
        private PasswordHasher $hasher,
        private string $origin,
        private int $minutes,
        private int $maxAttempts,
    ) {
        $local = preg_match('~^https?://localhost(?::([1-9][0-9]{0,4}))?$~iD', $origin, $matches)
            && (int) ($matches[1] ?? 0) <= 65535;
        if ((!$local && !preg_match('~^https://[a-z0-9.-]+$~iD', $origin)) || $minutes < 1 || $maxAttempts < 1) {
            throw new \InvalidArgumentException();
        }
    }

    /**
     * Блокирует учётную запись в текущей транзакции и проверяет возможность активации.
     *
     * @param int $id идентификатор пользователя
     *
     * @return bool true для неподтверждённой записи без даты закрытия
     */
    private function pendingActivation(int $id): bool
    {
        $user = $this->repo->row('SELECT confirmed,closed_at FROM user WHERE id=:id FOR UPDATE', compact('id'));

        return !$user['confirmed'] && null === $user['closed_at'];
    }

    /**
     * Передаёт очередное письмо почтовому транспорту.
     *
     * @param TransportInterface $transport почтовый транспорт
     * @param Address            $from      адрес отправителя
     *
     * @return bool true, если письмо передано транспорту
     */
    public function sendNext(TransportInterface $transport, Address $from): bool
    {
        return $this->deliver(static function (string $to, string $subject, #[\SensitiveParameter] string $body) use ($transport, $from): void {
            $transport->send(new Email($from, [new Address($to)], $subject, text: $body));
        });
    }

    /**
     * Сбрасывает прежнюю ссылку и ставит письмо в очередь повторно после проверки адреса вызывающей стороной.
     *
     * @param int $id идентификатор пользователя
     *
     * @return bool true, если повторная отправка разрешена и запланирована
     */
    public function requeue(int $id): bool
    {
        return $this->repo->atomic(fn() => $this->pendingActivation($id)
                && 1 === $this->repo->db->execute(
                    <<<'SQL'
                            UPDATE registration_delivery SET token_digest=NULL,token_until=NULL,
                            state='queued',next_try_at=UTC_TIMESTAMP(6) WHERE user_id=:id AND state='sent'
                            AND expires_at>UTC_TIMESTAMP(6) AND next_try_at<=UTC_TIMESTAMP(6) AND attempts<:max
                        SQL,
                    compact('id') + ['max' => $this->maxAttempts],
                ));
    }

    /**
     * Резервирует задание, сохраняет хеш токена и отправляет письмо вне транзакции.
     *
     * @param callable(string,string,string):void $send обработчик отправки, принимающий адрес, тему и текст письма
     *
     * @return bool true, если обработчик отправил письмо
     *
     * @throws \RuntimeException обработчик отправки завершился ошибкой
     */
    public function deliver(callable $send): bool
    {
        $item = $this->repo->db->query(
            <<<'SQL'
                    SELECT d.user_id FROM registration_delivery d
                    JOIN user u ON u.id=d.user_id
                    WHERE u.confirmed=0 AND u.closed_at IS NULL AND d.state<>'sent'
                    AND d.attempts<:max AND d.next_try_at<=UTC_TIMESTAMP(6) AND d.expires_at>UTC_TIMESTAMP(6)
                    ORDER BY d.next_try_at, d.user_id LIMIT 1
                SQL,
            ['max' => $this->maxAttempts],
        )->fetch();
        if (!$item) {
            return false;
        }
        $id = $item['user_id'];
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token, true);
        $claimed = $this->repo->atomic(function () use ($id, $hash) {
            if (!$this->pendingActivation($id)) {
                return false;
            }

            return $this->repo->db->execute(
                <<<'SQL'
                        UPDATE registration_delivery SET token_digest=:hash,
                        token_until=LEAST(expires_at,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL :minutes MINUTE)),
                        attempts=attempts+1,state='sending',next_try_at=UTC_TIMESTAMP(6)+INTERVAL 5 MINUTE
                        WHERE user_id=:id AND state<>'sent' AND attempts<:max AND next_try_at<=UTC_TIMESTAMP(6)
                        AND expires_at>UTC_TIMESTAMP(6)
                    SQL,
                compact('id', 'hash') + ['minutes' => $this->minutes, 'max' => $this->maxAttempts],
            );
        });
        if (!$claimed) {
            return false;
        }
        $recipient = $this->repo->db->query(
            <<<'SQL'
                    SELECT u.email FROM user u JOIN registration_delivery d ON d.user_id=u.id
                    WHERE u.confirmed=0 AND u.closed_at IS NULL AND token_digest=:hash
                    AND token_until>UTC_TIMESTAMP(6)
                SQL,
            compact('hash'),
        )->fetch();
        if (!$recipient) {
            return false;
        }

        try {
            $send(
                $recipient['email'],
                'Подтверждение регистрации',
                "Чтобы задать пароль, откройте одноразовую ссылку в течение {$this->minutes} мин.\n"
                . $this->origin . '/user/activate#' . $token . "\nЕсли вы не регистрировались, проигнорируйте письмо.",
            );
        } catch (\Throwable) {
            $this->repo->db->execute(
                <<<'SQL'
                        UPDATE registration_delivery SET state='queued',token_digest=NULL,token_until=NULL
                        WHERE token_digest=:hash
                    SQL,
                compact('hash'),
            );

            throw new \RuntimeException('delivery_failed');
        }
        $this->repo->db->execute("UPDATE registration_delivery SET state='sent' WHERE token_digest=:hash", compact('hash'));

        return true;
    }

    /**
     * Погашает действующую ссылку и устанавливает пароль неподтверждённого аккаунта в одной транзакции.
     *
     * @param string $token    одноразовый токен из ссылки активации
     * @param string $password новый пароль пользователя
     *
     * @throws \DomainException ссылка или параметры активации недействительны
     */
    public function activate(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || strlen($password) < 6 || strlen($password) > 1024 || trim($password) !== $password) {
            throw new \DomainException('invalid_activation');
        }
        $hash = hash('sha256', $token, true);
        $id = $this->repo->row('SELECT user_id FROM registration_delivery WHERE token_digest=:hash', compact('hash'))['user_id'];
        $passwordHash = $this->hasher->hash($password);
        $this->repo->atomic(function () use ($id, $hash, $passwordHash): void {
            if (!$this->pendingActivation($id)) {
                throw new \DomainException('invalid_activation');
            }
            $this->repo->write(
                <<<'SQL'
                        DELETE FROM registration_delivery WHERE user_id=:id AND token_digest=:hash
                        AND token_until>UTC_TIMESTAMP(6) AND expires_at>UTC_TIMESTAMP(6)
                    SQL,
                compact('id', 'hash'),
            );
            $this->repo->write('UPDATE user SET confirmed=1,password=:passwordHash WHERE id=:id AND confirmed=0 AND closed_at IS NULL', compact('id', 'passwordHash'));
        });
    }
}

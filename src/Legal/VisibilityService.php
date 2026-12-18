<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Скрывает и восстанавливает подписи и материалы. Вызывающая сторона проверяет полномочия оператора до обращения к сервису.
 */
final readonly class VisibilityService
{
    /**
     * Подключает хранилище для изменения видимости и записи решения оператора.
     *
     * @param LegalRepository $repo соединение и операции с данными в транзакции
     */
    public function __construct(private LegalRepository $repo) {}

    /**
     * Снимает ограничение с подписи активного участника или проверенной редакции материала.
     *
     * @param string  $scope    тип объекта, signature, topic или message
     * @param int     $id       идентификатор пользователя, темы или сообщения
     * @param string  $case     ключ дела оператора в виде 32 шестнадцатеричных символов
     * @param ?string $expected идентификатор проверенного события при восстановлении материала, иначе null
     */
    public function approve(string $scope, int $id, string $case, ?string $expected = null): void
    {
        $this->change($scope, $id, $case, true, $expected);
    }

    /**
     * Скрывает подпись вместе с аватаром, тему со всеми ответами или отдельное сообщение.
     *
     * @param string $scope тип объекта, signature, topic или message
     * @param int    $id    идентификатор пользователя, темы или сообщения
     * @param string $case  ключ дела оператора в виде 32 шестнадцатеричных символов
     */
    public function restrict(string $scope, int $id, string $case): void
    {
        $this->change($scope, $id, $case, false, null);
    }

    /**
     * В одной транзакции меняет признак скрытия и записывает решение в журнал.
     *
     * @param string  $scope    тип объекта, signature, topic или message
     * @param int     $id       идентификатор пользователя, темы или сообщения
     * @param string  $case     ключ дела оператора в виде 32 шестнадцатеричных символов
     * @param bool    $approve  признак снятия ограничения
     * @param ?string $expected идентификатор проверенного события при восстановлении материала, иначе null
     *
     * @throws \DomainException неверное дело, объект недоступен или редакция устарела
     */
    private function change(string $scope, int $id, string $case, bool $approve, ?string $expected): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $case)) {
            throw new \DomainException('invalid_case');
        }
        $this->repo->atomic(function () use ($scope, $id, $case, $approve, $expected): void {
            if ('signature' === $scope) {
                $account = $this->repo->lockAccount($id);
                if ($approve && (!$account['confirmed'] || null !== $account['closed_at'] || 'self' !== $account['actor_kind'])) {
                    throw new \DomainException('forbidden');
                }
                $this->repo->db->execute(
                    'UPDATE forum_user SET signature_hidden=:hidden WHERE user_id=:id',
                    ['hidden' => $approve ? 0 : 1, 'id' => $id],
                );
            } else {
                $table = match ($scope) {
                    'topic' => 'forum_topic', 'message' => 'forum_messages', default => throw new \DomainException('invalid_scope'),
                };
                $row = $this->repo->row("SELECT current_event_id FROM {$table} WHERE id=:id FOR UPDATE", compact('id'));
                if ($approve && (!$row['current_event_id'] || (string) $row['current_event_id'] !== $expected)) {
                    throw new \DomainException('revision_conflict');
                }
                $this->repo->db->execute(
                    "UPDATE {$table} SET hidden=:hidden WHERE id=:id",
                    ['id' => $id, 'hidden' => $approve ? 0 : 1],
                );
            }
            $this->repo->write(
                <<<'SQL'
                        INSERT INTO forum_visibility_event(scope,object_id,approved,case_key,occurred_at)
                        VALUES(:scope,:id,:approved,UNHEX(:case),UTC_TIMESTAMP(6))
                    SQL,
                compact('scope', 'id', 'case') + ['approved' => (int) $approve],
            );
        });
    }
}

<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/** Ставит письма в общую очередь внутри бизнес-транзакции. */
final readonly class MailQueue
{
    public function __construct(private LegalRepository $repo) {}

    /**
     * Добавляет задание, связанное с событием и сроком его действия.
     *
     * @param string   $kind      вид письма
     * @param int      $userId    идентификатор участника
     * @param string   $eventKey  уникальный ключ события
     * @param string   $expiresAt срок действия в UTC
     * @param null|int $version   версия авторизации для писем о пароле
     */
    public function enqueue(string $kind, int $userId, string $eventKey, string $expiresAt, ?int $version = null): void
    {
        if (0 === $this->repo->db->transactionLevel || !in_array($kind, ['registration', 'password_reset', 'password_changed'], true)
            || $userId < 1 || '' === $eventKey || strlen($eventKey) > 128
            || ('registration' !== $kind && null === $version)) {
            throw new \InvalidArgumentException('invalid_mail_job');
        }
        $this->repo->write(
            <<<'SQL'
                    INSERT INTO mail_queue(kind,user_id,event_key,auth_version,created_at,expires_at,state,next_try_at)
                    VALUES(:kind,:userId,:eventKey,:version,UTC_TIMESTAMP(6),:expiresAt,'queued',UTC_TIMESTAMP(6))
                SQL,
            compact('kind', 'userId', 'eventKey', 'version', 'expiresAt'),
        );
    }
}

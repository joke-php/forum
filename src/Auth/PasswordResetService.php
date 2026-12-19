<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Forum\Legal\LegalRepository;
use Vasoft\Joke\Forum\Legal\MailQueue;

/** Управляет заявками на восстановление и одноразовой сменой пароля. */
final readonly class PasswordResetService
{
    public function __construct(
        private LegalRepository $repo,
        private MailQueue $queue,
        private PasswordHasher $hasher,
        private PasswordResetLimiter $limiter,
        private int $maxAttempts,
    ) {
        if ($maxAttempts < 1) {
            throw new \InvalidArgumentException('invalid_attempt_limit');
        }
    }

    /** Принимает адрес, не раскрывая состояние соответствующего аккаунта. */
    public function request(string $email): void
    {
        $email = trim($email);
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('invalid_email');
        }
        $started = microtime(true);

        try {
            if ($this->limiter->consume('email', strtolower($email), 3, 3600) > 0) {
                return;
            }
            $row = $this->repo->db->query('SELECT id FROM user WHERE email=:email', compact('email'))->fetch();
            if (!$row) {
                return;
            }
            $id = (int) $row['id'];
            $this->repo->atomic(function () use ($id): void {
                try {
                    $user = $this->repo->lockAccount($id);
                } catch (\DomainException) {
                    return;
                }
                if (!$this->eligible($user)) {
                    return;
                }
                $current = $this->repo->db->query(
                    <<<'SQL'
                            SELECT r.user_id FROM password_reset r
                            WHERE r.user_id=:id AND r.auth_version=:version AND r.expires_at>UTC_TIMESTAMP(6)
                            AND (r.token_until>UTC_TIMESTAMP(6) OR EXISTS (
                                SELECT 1 FROM mail_queue q WHERE q.user_id=r.user_id AND q.kind='password_reset'
                                AND q.state IN ('queued','sending') AND q.attempts<:max AND q.expires_at>UTC_TIMESTAMP(6)
                            )) FOR UPDATE
                        SQL,
                    ['id' => $id, 'version' => $user['auth_version'], 'max' => $this->maxAttempts],
                )->fetch();
                if ($current) {
                    return;
                }
                $this->repo->db->execute("DELETE FROM mail_queue WHERE user_id=:id AND kind='password_reset'", compact('id'));
                $this->repo->db->execute('DELETE FROM password_reset WHERE user_id=:id', compact('id'));
                $this->repo->write(
                    <<<'SQL'
                            INSERT INTO password_reset(user_id,auth_version,expires_at)
                            VALUES(:id,:version,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 1 HOUR))
                        SQL,
                    ['id' => $id, 'version' => $user['auth_version']],
                );
                $expiry = $this->repo->row('SELECT expires_at FROM password_reset WHERE user_id=:id', compact('id'))['expires_at'];
                $this->queue->enqueue('password_reset', $id, 'reset:' . bin2hex(random_bytes(16)), $expiry, (int) $user['auth_version']);
            });
        } finally {
            $remaining = 100000 - (int) ((microtime(true) - $started) * 1000000);
            if ($remaining > 0) {
                usleep($remaining);
            }
        }
    }

    /** Погашает действующий код и отзывает все прежние сеансы. */
    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirm): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new \DomainException('invalid_token');
        }
        if ($password !== $confirm || strlen($password) < 6 || strlen($password) > 1024
            || trim($password) !== $password || !$this->hasher->accepts($password)) {
            throw new \DomainException('invalid_password');
        }
        $digest = hash('sha256', $token, true);
        $row = $this->repo->db->query('SELECT user_id FROM password_reset WHERE token_digest=:digest', compact('digest'))->fetch();
        if (!$row) {
            throw new \DomainException('invalid_token');
        }
        $id = (int) $row['user_id'];
        $passwordHash = $this->hasher->hash($password);
        $this->repo->atomic(function () use ($id, $digest, $passwordHash): void {
            try {
                $user = $this->repo->lockAccount($id);
            } catch (\DomainException) {
                throw new \DomainException('invalid_token');
            }
            if (!$this->eligible($user)) {
                throw new \DomainException('invalid_token');
            }
            $version = (int) $user['auth_version'];
            $valid = $this->repo->db->query(
                <<<'SQL'
                        SELECT user_id FROM password_reset WHERE user_id=:id AND token_digest=:digest
                        AND auth_version=:version AND expires_at>UTC_TIMESTAMP(6) AND token_until>UTC_TIMESTAMP(6) FOR UPDATE
                    SQL,
                compact('id', 'digest', 'version'),
            )->fetch();
            if (!$valid) {
                throw new \DomainException('invalid_token');
            }
            $this->repo->write(
                'UPDATE user SET password=:passwordHash,auth_version=auth_version+1 WHERE id=:id AND auth_version=:version',
                compact('id', 'passwordHash', 'version'),
            );
            $this->repo->write(
                'DELETE FROM password_reset WHERE user_id=:id AND token_digest=:digest',
                compact('id', 'digest'),
            );
            $this->repo->db->execute('DELETE FROM user_remember_tokens WHERE user_id=:id', compact('id'));
            $this->repo->db->execute(
                "DELETE FROM mail_queue WHERE user_id=:id AND kind='password_reset'",
                compact('id'),
            );
            $expiry = $this->repo->row('SELECT DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 1 DAY) AS expiry')['expiry'];
            $this->queue->enqueue(
                'password_changed',
                $id,
                'password_changed:' . $id . ':' . ($version + 1),
                $expiry,
                $version + 1,
            );
        });
    }

    /**
     * Проверяет состояние заблокированной записи аккаунта и профиля.
     *
     * @param array<string,mixed> $user поля аккаунта и профиля
     */
    private function eligible(array $user): bool
    {
        return (bool) $user['confirmed'] && null === $user['closed_at'] && 'self' === $user['actor_kind'] && (bool) $user['unblocked'];
    }
}

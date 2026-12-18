<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth\Base;

use Vasoft\Joke\Auth\User;
use Vasoft\Joke\Collections\PropsCollection;
use Vasoft\Joke\Contract\Auth\AuthenticatorInterface;
use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Db\Sql\Contract\ConnectionInterface;
use Vasoft\Joke\Db\Sql\Exceptions\QueryException;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Response\Response;
use Vasoft\Joke\Forum\Legal\Actor;
use Vasoft\Joke\Forum\Legal\LegalRepository;

class CookieAuthenticator implements AuthenticatorInterface
{
    public const string VAR_USER_DATA = 'JOKE_AUTH_USER';
    private readonly ConnectionInterface $connection;

    public function __construct(
        private readonly HttpRequest $request,
        ConnectionManager $connectionManager,
    ) {
        $this->connection = $connectionManager->connection();
    }

    public function authenticate(): ?UserInterface
    {
        $token = $this->request->cookies->getString(self::VAR_USER_DATA, '');
        if ('' === $token) {
            return null;
        }
        $result = $this->connection->query(
            <<<'SQL'
                SELECT t.user_id, t.auth_version
                FROM user_remember_tokens t
                INNER JOIN v_forum_eligible_user u ON u.id = t.user_id
                WHERE t.token = :token
                  AND t.expires_at >= NOW()
                  AND COALESCE(t.auth_version, 0) = COALESCE(u.auth_version, 0)
                LIMIT 1
                SQL,
            ['token' => $token],
        );
        $exists = $result->fetch();
        if (false !== $exists) {
            $authVersion = (int) ($exists['auth_version'] ?? 0);

            return new User($exists['user_id'], new PropsCollection(['authenticated_auth_version' => $authVersion]));
        }

        return null;
    }

    public function revokeCurrent(Response $response): void
    {
        $response->cookies->add(static::VAR_USER_DATA, '', lifetime: 0, secure: true, httpOnly: true);
        $token = $this->request->cookies->getString(self::VAR_USER_DATA, '');
        if ('' === $token) {
            return;
        }
        $this->revokeToken($token);
    }

    public function save(UserInterface $user, Response $response, int $authVersion): void
    {
        // 30 дней
        $ttl = 2592000;
        $token = bin2hex(random_bytes(32));
        $expiresAt = new \DateTimeImmutable()->modify("+{$ttl} seconds");
        $saved = (new LegalRepository($this->connection))->eligible(
            Actor::from(new User($user->id, new PropsCollection(['authenticated_auth_version' => $authVersion]))),
            fn() => $this->connection->execute(
                <<<'SQL'
                    INSERT INTO user_remember_tokens (user_id, token, expires_at, auth_version)
                    VALUES (:user_id, :token, :expires_at, :auth_version)
                    SQL,
                [
                    'user_id' => $user->id,
                    'token' => $token,
                    'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
                    'auth_version' => $authVersion,
                ],
            ),
        );
        if (!$saved) {
            return;
        }
        $response->cookies->add(
            static::VAR_USER_DATA,
            $token,
            lifetime: $ttl,
            secure: true,
            httpOnly: true,
        );
    }

    /**
     * Удаляет токен (при выходе или использовании).
     *
     * @param string $token Токен для удаления
     *
     * @throws QueryException
     */
    public function revokeToken(string $token): void
    {
        $this->connection->execute(
            'DELETE FROM user_remember_tokens WHERE token = :token',
            ['token' => $token],
        );
    }

    /**
     * Удаляет все токены пользователя.
     *
     * @param int $userId ID пользователя
     *
     * @throws QueryException
     */
    public function revokeAllUserTokens(int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM user_remember_tokens WHERE user_id = :user_id',
            ['user_id' => $userId],
        );
    }

    /**
     * Очищает истёкшие токены.
     */
    public function cleanupExpiredTokens(): void
    {
        $this->connection->execute(
            'DELETE FROM user_remember_tokens WHERE expires_at <= NOW()',
        );
    }
}

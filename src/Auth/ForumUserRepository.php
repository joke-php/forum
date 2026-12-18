<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Auth\User;
use Vasoft\Joke\Collections\PropsCollection;
use Vasoft\Joke\Config\Exceptions\ConfigException;
use Vasoft\Joke\Container\Exceptions\ParameterResolveException;
use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Db\Sql\Contract\ConnectionInterface;
use Vasoft\Joke\Db\Sql\Exceptions\ConnectionException;
use Vasoft\Joke\Forum\Legal\Actor;
use Vasoft\Joke\Forum\Legal\LegalRepository;

/**
 * Репозиторий для работы с пользователями форума.
 *
 * Предоставляет методы для управления данными пользователей форума,
 * включая проверку пароля и ограничений профиля.
 */
class ForumUserRepository
{
    // Для неизвестных логинов используем те же параметры Argon2id, что и для обычных паролей.
    private const string DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=3$ZzR1dGN2ci43YjAuUEJYTw$p17zYgYkGlet1C3OTgdhr3HZZyNMLtLdPT3frC1jytk';

    private ConnectionInterface $connection;

    /**
     * Конструктор репозитория пользователей форума.
     *
     * @param ConnectionManager $connectionManager Менеджер подключений к базе данных
     *
     * @throws ConfigException           При ошибках конфигурации
     * @throws ParameterResolveException При ошибках связывания параметров
     * @throws ConnectionException       При ошибках соединения
     */
    public function __construct(
        ConnectionManager $connectionManager,
        private readonly PasswordHasher $passwordHasher,
    ) {
        $this->connection = $connectionManager->connection();
    }

    public function getByEmailAndPassword(string $email, #[\SensitiveParameter] string $password): ?User
    {
        $result = $this->connection->query(
            <<<'SQL'
                    SELECT u.id, u.email, f.nickname, u.password, u.auth_version,
                        CASE
                            WHEN f.blocked_to IS NULL THEN 0
                            WHEN f.blocked_to < NOW() THEN 0
                            ELSE 1
                            END as banned
                        FROM forum_user f
                        INNER JOIN user u ON u.id = f.user_id
                        WHERE u.confirmed=1 AND u.closed_at IS NULL AND u.actor_kind='self' AND (u.blocked_to IS NULL OR u.blocked_to<NOW()) AND u.email = :email
                        LIMIT 1
                SQL,
            ['email' => $email],
        );

        $exists = $result->fetch();
        if (!isset($exists['password'])) {
            $this->passwordHasher->verify($password, self::DUMMY_PASSWORD_HASH);

            return null;
        }
        if ($this->passwordHasher->verify($password, $exists['password'])) {
            $props = new PropsCollection([
                'forum_nickname' => $exists['nickname'],
                'email' => $exists['email'],
                'banned' => 1 === (int) $exists['banned'],
                'auth_version' => (int) ($exists['auth_version'] ?? 0),
            ]);

            return new User($exists['id'], $props);
        }

        return null;
    }

    public function getActive(int $id): ?User
    {
        $result = $this->connection->query(
            <<<'SQL'
                SELECT u.id,
                u.email,
                f.nickname,
                u.last_visit, eligible.id AS eligible,
                u.auth_version,
                CASE
                       WHEN f.blocked_to IS NULL THEN 0
                       WHEN f.blocked_to < NOW() THEN 0
                       ELSE 1
                       END as banned,
                   f.blocked_to
                FROM forum_user f
                         INNER JOIN user u ON u.id = f.user_id
                LEFT JOIN v_forum_eligible_user eligible ON eligible.id=u.id
                WHERE u.id = :id AND u.confirmed=1 AND u.closed_at IS NULL AND u.actor_kind='self'
                  and (u.blocked_to <= NOW() or u.blocked_to IS NULL)
                LIMIT 1
                SQL,
            ['id' => $id],
        );

        $exists = $result->fetch();
        if ($exists) {
            $props = new PropsCollection([
                'forum_nickname' => $exists['eligible'] ? $exists['nickname'] : '',
                'email' => $exists['eligible'] ? $exists['email'] : '',
                'restricted' => null === $exists['eligible'],
                'last_visit' => $exists['last_visit'],
                'auth_version' => (int) ($exists['auth_version'] ?? 0),
                'banned' => 1 === (int) $exists['banned'],
                'banned_to' => $exists['blocked_to'],
            ]);

            return new User((int) $exists['id'], $props);
        }

        return null;
    }

    public function getAuthVersion(int $id): ?int
    {
        $result = $this->connection->query(
            <<<'SQL'
                    SELECT auth_version FROM user
                    WHERE id=:id AND confirmed=1 AND closed_at IS NULL AND actor_kind='self' LIMIT 1
                SQL,
            ['id' => $id],
        );
        $user = $result->fetch();

        return false === $user ? null : (int) ($user['auth_version'] ?? 0);
    }

    public function setVisit(User $user): void
    {
        (new LegalRepository($this->connection))->eligible(Actor::from($user), fn() => $this->connection->execute('UPDATE user SET last_visit=NOW() WHERE id=:id', ['id' => $user->id]));
    }

    public function updatePassword(UserInterface $user, #[\SensitiveParameter] string $password, int $authVersion): bool
    {
        $passwordHash = $this->passwordHasher->hash($password);

        return (new LegalRepository($this->connection))->eligible(Actor::from($user), fn() => 1 === $this->connection->execute(
            'UPDATE user SET password=:password,auth_version=auth_version+1 WHERE id=:id AND auth_version=:auth_version',
            ['password' => $passwordHash, 'id' => $user->id, 'auth_version' => $authVersion],
        ));
    }

    public function getUserData(int $id): false|array
    {
        $queryResult = $this->connection->query(
            <<<'SQL'
                    SELECT u.id, f.nickname, f.blocked_to, u.email
                    FROM forum_user f
                    INNER JOIN user u ON u.id = f.user_id
                    JOIN v_forum_eligible_user eligible ON eligible.id=u.id WHERE u.id = :id
                SQL,
            ['id' => $id],
        );

        return $queryResult->fetch();
    }

    public function fillUserByIds(array $users): array
    {
        if (empty($users)) {
            return [];
        }
        $ids = array_keys($users);
        $users = array_fill_keys($ids, ['nickname' => 'Участник', 'avatar' => '']);

        $placeholders = implode(
            ',',
            array_map(
                static fn(int $i): string => ":id_{$i}",
                array_keys($ids),
            ),
        );

        $params = array_combine(
            array_map(static fn(int $i): string => ":id_{$i}", array_keys($ids)),
            $ids,
        );

        $queryResult = $this->connection->query(
            <<<SQL
                    SELECT f.user_id id,f.nickname
                    FROM forum_user f JOIN v_forum_eligible_user e ON e.id=f.user_id
                    WHERE f.signature_hidden=0 AND f.user_id IN ({$placeholders})
                SQL,
            $params,
        );

        foreach ($queryResult as $user) {
            $users[(int) $user['id']] = [
                'nickname' => $user['nickname'],
                'avatar' => '/avatar/' . rawurlencode($user['nickname']),
            ];
        }

        return $users;
    }

    public function exists(int $id): bool
    {
        $result = $this->connection->query(
            <<<'SQL'
                SELECT user_id
                FROM forum_user
                WHERE user_id = :id
                SQL,
            [
                'id' => $id,
            ],
        );

        return false !== $result->fetch();
    }

    public function canPublishNickname(string $nickname): bool
    {
        return (bool) $this->connection->query(
            <<<'SQL'
                    SELECT f.user_id FROM forum_user f JOIN v_forum_eligible_user e ON e.id=f.user_id
                    WHERE f.signature_hidden=0 AND f.nickname=BINARY :nickname
                SQL,
            compact('nickname'),
        )->fetch();
    }

    public function block(int $id, \DateTimeImmutable $date): bool
    {
        $this->connection->execute(
            'UPDATE forum_user SET blocked_to = :date where user_id = :id',
            ['id' => $id, 'date' => $date->format('Y-m-d H:i:s')],
        );

        return true;
    }

    public function unblock(int $id): bool
    {
        $this->connection->execute(
            'UPDATE forum_user SET blocked_to = null where user_id = :id',
            ['id' => $id],
        );

        return true;
    }
}

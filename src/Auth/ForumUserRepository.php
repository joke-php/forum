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
use Vasoft\Joke\Db\Sql\Exceptions\QueryException;
use Vasoft\Joke\Forum\Auth\Base\AuthRepository;

/**
 * Репозиторий для работы с пользователями форума.
 *
 * Предоставляет методы для управления данными пользователей форума,
 * включая поиск по ник/email и регистрацию новых пользователей.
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
     * @param AuthRepository    $authRepository    Репозиторий базовой аутентификации
     *
     * @throws ConfigException           При ошибках конфигурации
     * @throws ParameterResolveException При ошибках связывания параметров
     * @throws ConnectionException       При ошибках соединения
     */
    public function __construct(
        ConnectionManager $connectionManager,
        private readonly AuthRepository $authRepository,
        private readonly PasswordHasher $passwordHasher,
    ) {
        $this->connection = $connectionManager->connection();
    }

    /**
     * Ищет пользователя по nickname или email.
     *
     * Выполняет поиск пользователя в таблице forum_user с объединением
     * с таблицей user для получения email. Возвращает первого найденного
     * пользователя или null, если пользователь не найден.
     *
     * @param string $email    Email адрес для поиска
     * @param string $nickname Nickname пользователя для поиска
     *
     * @return null|User Объект пользователя или null, если не найден
     *
     * @throws QueryException При ошибке выполнения запроса к базе данных
     *
     * @todo Прямой запрос к таблице другого модуля использовать построитель запросов когда будет готов
     */
    public function getByNicknameOrEmail(string $email, string $nickname): ?User
    {
        $result = $this->connection->query(
            <<<'SQL'
                    SELECT u.id, u.email, f.nickname,
                           CASE
                            WHEN f.blocked_to IS NULL THEN 0
                            WHEN f.blocked_to < NOW() THEN 0
                            ELSE 1
                            END as banned
                     FROM forum_user f
                     INNER JOIN user u ON u.id = f.user_id
                     WHERE f.nickname = :nickname OR u.email = :email
                     LIMIT 1
                SQL,
            ['nickname' => $nickname, 'email' => $email],
        );

        $exists = $result->fetch();
        if ($exists) {
            $props = new PropsCollection([
                'forum_nickname' => $exists['nickname'],
                'email' => $exists['email'],
                'banned' => 1 === (int) $exists['banned'],
            ]);

            return new User($exists['id'], $props);
        }

        return null;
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
                        WHERE u.email = :email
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
                u.last_visit,
                u.auth_version,
                CASE
                       WHEN f.blocked_to IS NULL THEN 0
                       WHEN f.blocked_to < NOW() THEN 0
                       ELSE 1
                       END as banned,
                   f.blocked_to
                FROM forum_user f
                         INNER JOIN user u ON u.id = f.user_id
                WHERE u.id = :id
                  and (u.blocked_to <= NOW() or u.blocked_to IS NULL)
                LIMIT 1
                SQL,
            ['id' => $id],
        );

        $exists = $result->fetch();
        if ($exists) {
            $props = new PropsCollection([
                'forum_nickname' => $exists['nickname'],
                'email' => $exists['email'],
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
            'SELECT auth_version FROM user WHERE id = :id LIMIT 1',
            ['id' => $id],
        );
        $user = $result->fetch();

        return false === $user ? null : (int) ($user['auth_version'] ?? 0);
    }

    /**
     * Добавляет нового пользователя форума.
     *
     * Сначала создает запись в базовой таблице пользователей через AuthRepository,
     * затем добавляет специфичные для форума данные (nickname) в таблицу forum_user.
     *
     * @param string $email    Email адрес пользователя
     * @param string $password Хеш пароля пользователя
     * @param string $nickname Ник пользователя на форуме
     *
     * @return int Идентификатор созданного пользователя
     *
     * @throws QueryException При ошибке выполнения запроса к базе данных
     */
    public function add(string $email, string $password, string $nickname): int
    {
        $passwordHash = $this->passwordHasher->hash($password);
        $id = $this->authRepository->add($email, $passwordHash);

        $this->connection->execute(
            'INSERT INTO forum_user (user_id, nickname) values (:user_id, :nickname) ',
            ['user_id' => $id, 'nickname' => $nickname],
        );

        $result = $this->connection->query("select id from role where module = 'forum' and name='user'");
        $exist = $result->fetch();
        if ($exist) {
            $this->connection->execute(
                'INSERT INTO user_role (user_id, role_id) values (:user_id, :role_id) ',
                ['user_id' => $id, 'role_id' => $exist['id']],
            );
        }

        return $id;
    }

    public function setVisit(User $user): void
    {
        $this->connection->execute(
            'UPDATE user SET last_visit = :last_visit where id = :user_id',
            ['user_id' => $user->id, 'last_visit' => new \DateTime()->format('Y-m-d H:i:s')],
        );
    }

    public function updatePassword(UserInterface $user, string $password, int $authVersion): bool
    {
        $passwordHash = $this->passwordHasher->hash($password);

        return 1 === $this->connection->execute(
            'UPDATE user SET password = :password, auth_version = auth_version + 1 WHERE id = :id AND auth_version = :auth_version',
            ['password' => $passwordHash, 'id' => $user->id, 'auth_version' => $authVersion],
        );
    }
    public function getUserData(int $id): false|array{
        $queryResult = $this->connection->query(
            <<<SQL
                    SELECT u.id, f.nickname, f.blocked_to, u.email
                    FROM forum_user f
                    INNER JOIN user u ON u.id = f.user_id
                    WHERE u.id = :id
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
                    SELECT u.id, f.nickname, IF((f.blocked_to <= NOW() or f.blocked_to IS NULL), 0, 1) AS blocked
                    FROM forum_user f
                    INNER JOIN user u ON u.id = f.user_id
                    WHERE u.id IN ({$placeholders})
                SQL,
            $params,
        );

        foreach ($queryResult as $user) {
            $users[(int) $user['id']] = [
                'id' => (int) $user['id'],
                'nickname' => $user['nickname'],
                'blocked' => 1 === $user['blocked'],
                // @todo получать из роута
                'avatar' => '/avatar/' . urlencode($user['nickname']),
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
    public function nicknameExists(string $nickname): bool
    {
        $result = $this->connection->query(
            <<<'SQL'
                SELECT user_id
                FROM forum_user
                WHERE nickname = :nickname
                SQL,
            [
                'nickname' => $nickname,
            ],
        );

        return false !== $result->fetch();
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

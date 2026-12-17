<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Auth\User;
use Vasoft\Joke\Cache\FileCache;
use Vasoft\Joke\Support\FileSystem;

readonly class LoginAttemptLimiter
{
    private const int MAX_FAILURES = 5;
    private const int WINDOW = 900;
    private const int COOLDOWN = 60;

    private FileCache $cache;

    public function __construct(FileSystem $files, private ForumUserRepository $users)
    {
        $this->cache = new FileCache($files)->setPrefix('forum_login_attempts');
    }

    /** @return array{user: ?User, retryAfter: int} */
    public function verify(string $email, #[\SensitiveParameter] string $password): array
    {
        $user = null;
        /** @var array{failures: list<int>, blockedUntil: int} $state */
        $state = $this->cache->modify(
            hash('sha256', strtolower($email)),
            function (mixed $state) use ($email, $password, &$user): array {
                $now = time();
                if (($state['blockedUntil'] ?? 0) > $now) {
                    return $state;
                }

                $user = $this->users->getByEmailAndPassword($email, $password);
                if (null !== $user) {
                    return ['failures' => [], 'blockedUntil' => 0];
                }

                $now = time();
                $failures = array_filter(
                    $state['failures'] ?? [],
                    static fn(int $at): bool => $at > $now - self::WINDOW,
                );
                $failures[] = $now;

                return [
                    'failures' => array_slice($failures, -self::MAX_FAILURES),
                    'blockedUntil' => count($failures) >= self::MAX_FAILURES ? $now + self::COOLDOWN : 0,
                ];
            },
            self::WINDOW,
        );

        return ['user' => $user, 'retryAfter' => max(0, $state['blockedUntil'] - time())];
    }
}

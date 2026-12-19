<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Cache\FileCache;
use Vasoft\Joke\Support\FileSystem;

/** Ограничивает запросы восстановления независимо от входа. */
final readonly class PasswordResetLimiter
{
    private FileCache $cache;

    public function __construct(FileSystem $files)
    {
        $this->cache = new FileCache($files)->setPrefix('forum_password_reset_limits');
    }

    /** Возвращает число секунд до разрешения очередного запроса. */
    public function consume(string $scope, string $value, int $limit, int $window): int
    {
        $now = time();
        $blocked = false;
        $state = $this->cache->modify(
            hash('sha256', $scope . ':' . $value),
            static function (mixed $previous) use ($now, $limit, $window, &$blocked): array {
                $hits = array_values(array_filter(is_array($previous) ? $previous : [], static fn($at) => is_int($at) && $at > $now - $window));
                if (count($hits) < $limit) {
                    $hits[] = $now;
                } else {
                    $blocked = true;
                }

                return $hits;
            },
            $window,
        );

        return $blocked ? max(1, $state[0] + $window - $now) : 0;
    }
}

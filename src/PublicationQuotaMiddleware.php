<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum;

use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Cache\FileCache;
use Vasoft\Joke\Contract\Middleware\MiddlewareInterface;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\RateLimiter\RateLimiterConfig;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Support\FileSystem;

readonly class PublicationQuotaMiddleware implements MiddlewareInterface
{
    private const int WINDOW = 30 * 24 * 60 * 60;

    private FileCache $cache;

    public function __construct(
        FileSystem $files,
        private AuthService $auth,
        private RateLimiterConfig $config,
        private ResponseBuilder $responses,
        private string $name,
        private int $limit,
    ) {
        $this->cache = new FileCache($files)->setPrefix('forum_publication_quota');
    }

    public function handle(HttpRequest $request, callable $next): mixed
    {
        if (!$this->config->enabled) {
            return $next($request);
        }

        $user = $this->auth->getUser();
        if (!$user->authorized || null === $user->id) {
            return $this->responses->buildResponse(JsonResponse::class)->setStatus(ResponseStatus::UNAUTHORIZED);
        }

        $response = null;
        // Проверяем квоту и публикуем под одной блокировкой для аккаунта и правила.
        /** @var array{count: int, resetAt: int} $quota */
        $quota = $this->cache->modify(
            $this->name . ':user:' . $user->id,
            function (mixed $quota) use ($request, $next, &$response): array {
                if (($quota['resetAt'] ?? 0) <= time()) {
                    $quota = ['count' => 0, 'resetAt' => 0];
                }
                if ($quota['count'] >= $this->limit) {
                    return $quota;
                }

                $response = $next($request);
                if ($response instanceof JsonResponse
                    && ResponseStatus::OK === $response->status
                    && true === ($response->getBody()['success'] ?? false)
                ) {
                    ++$quota['count'];
                    if (0 === $quota['resetAt']) {
                        $quota['resetAt'] = time() + self::WINDOW;
                    }
                }

                return $quota;
            },
            // Срок хранения записи должен истекать позже resetAt, заданного после успешной публикации.
            self::WINDOW * 2,
        );

        if (null !== $response) {
            return $response;
        }

        $blocked = $this->responses->buildResponse(JsonResponse::class)
            ->setStatus(ResponseStatus::TOO_MANY_REQUESTS)
            ->setBody([
                'success' => false,
                'message' => sprintf('Сработал месячный лимит (до %d публикаций за 30 дней).', $this->limit),
            ]);
        $blocked->headers->set('Retry-After', (string) max(0, $quota['resetAt'] - time()));

        return $blocked;
    }
}

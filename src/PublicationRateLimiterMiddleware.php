<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum;

use Vasoft\Joke\Contract\Http\RateLimiter\ClientIdentifierInterface;
use Vasoft\Joke\Contract\Http\RateLimiter\StorageInterface;
use Vasoft\Joke\Http\RateLimiter\RateLimiterConfig;
use Vasoft\Joke\Http\RateLimiter\RateLimiterMiddleware;
use Vasoft\Joke\Http\Response\Response;
use Vasoft\Joke\Http\Response\ResponseBuilder;

readonly class PublicationRateLimiterMiddleware extends RateLimiterMiddleware
{
    public function __construct(
        StorageInterface $storage,
        ClientIdentifierInterface $clientIdentifier,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
        private int $publicationLimit,
        int $window,
    ) {
        parent::__construct($storage, $clientIdentifier, $config, $builder, $publicationLimit, $window);
    }

    protected function buildBlockedResponse(int $remaining, int $resetTime): Response
    {
        $response = parent::buildBlockedResponse($remaining, $resetTime);
        $response->setBody([
            'success' => false,
            'message' => sprintf('Сработал минутный лимит (до %d попыток отправки).', $this->publicationLimit),
        ]);
        $response->headers->set('Retry-After', (string) max(0, $resetTime - time()));

        return $response;
    }
}

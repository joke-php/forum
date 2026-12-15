<?php

declare(strict_types=1);

use Vasoft\Joke\Auth\AuthMiddleware;
use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Auth\Rights\RightsChecker;
use Vasoft\Joke\Container\ServiceContainer;
use Vasoft\Joke\Contract\Http\RateLimiter\StorageInterface;
use Vasoft\Joke\Forum\Auth\AuthController;
use Vasoft\Joke\Forum\Demo\Controller;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\RateLimiter\Identifier\IpWithUserAgentIdentifier;
use Vasoft\Joke\Http\RateLimiter\RateLimiterConfig;
use Vasoft\Joke\Http\RateLimiter\RateLimiterMiddleware;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Middleware\StdMiddleware;
use Vasoft\Joke\Routing\Router;
use Vasoft\JokeAvatar\Controller\AvatarController;

$managerMiddleware = static fn(
    AuthService $authService,
    RightsChecker $rightsChecker,
    ResponseBuilder $responseBuilder,
) => new AuthMiddleware(
    $authService,
    $rightsChecker,
    $responseBuilder,
    ['forum:message.manage'],
    null,
);
$managerTopicMiddleware = static fn(
    AuthService $authService,
    RightsChecker $rightsChecker,
    ResponseBuilder $responseBuilder,
) => new AuthMiddleware(
    $authService,
    $rightsChecker,
    $responseBuilder,
    ['forum:topic.manage'],
    null,
);
$managerSectionMiddleware = static fn(
    AuthService $authService,
    RightsChecker $rightsChecker,
    ResponseBuilder $responseBuilder,
) => new AuthMiddleware(
    $authService,
    $rightsChecker,
    $responseBuilder,
    ['forum:section.manage'],
    null,
);
$managerUserMiddleware = static fn(
    AuthService $authService,
    RightsChecker $rightsChecker,
    ResponseBuilder $responseBuilder,
) => new AuthMiddleware(
    $authService,
    $rightsChecker,
    $responseBuilder,
    ['forum:user.manage'],
    null,
);
/** @todo Подумать над группами маршрутов */
$rateLimiter5in600Middleware = static fn(
    StorageInterface $storage,
    RateLimiterConfig $config,
    ResponseBuilder $builder,
) => new RateLimiterMiddleware(
    $storage,
    new IpWithUserAgentIdentifier(),
    $config,
    $builder,
    limit: 5,
    window: 600
);
$rateLimiter2in60Middleware = static fn(
    StorageInterface $storage,
    RateLimiterConfig $config,
    ResponseBuilder $builder,
) => new RateLimiterMiddleware(
    $storage,
    new IpWithUserAgentIdentifier(),
    $config,
    $builder,
    limit: 2,
    window: 60
);
$rateLimiter100in30Middleware = static fn(
    StorageInterface $storage,
    RateLimiterConfig $config,
    ResponseBuilder $builder,
) => new RateLimiterMiddleware(
    $storage,
    new IpWithUserAgentIdentifier(),
    $config,
    $builder,
    limit: 100,
    window: 30
);

/**
 * @var Router $router
 */
$router->get(
    path: '/avatar/{nickname}',
    handler: AvatarController::class,
    name: 'avatar.generate',
)->addMiddleware($rateLimiter100in30Middleware, StdMiddleware::RATE_LIMITER->value);
$router->post('/message', [Controller::class, 'addMessage'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware(
        static fn(
            AuthService $authService,
            RightsChecker $rightsChecker,
            ResponseBuilder $responseBuilder,
        ) => new AuthMiddleware(
            $authService,
            $rightsChecker,
            $responseBuilder,
            ['forum:message.add'],
            null,
        ),
    )
    ->addMiddleware($rateLimiter2in60Middleware, StdMiddleware::RATE_LIMITER->value);
$router->put('/message', [Controller::class, 'updateMessage'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerMiddleware);
$router->delete('/message/{id:int}', [Controller::class, 'deleteMessage'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerMiddleware);

$router->post('/topic', [Controller::class, 'addTopic'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware(
        static fn(
            AuthService $authService,
            RightsChecker $rightsChecker,
            ResponseBuilder $responseBuilder,
        ) => new AuthMiddleware(
            $authService,
            $rightsChecker,
            $responseBuilder,
            ['forum:topic.add'],
            null,
        ),
    )
    ->addMiddleware($rateLimiter2in60Middleware, StdMiddleware::RATE_LIMITER->value);
$router->put('/topic/{topicId:int}', [Controller::class, 'updateTopic'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerTopicMiddleware);
$router->delete('/topic/{id:int}', [Controller::class, 'deleteTopic'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerTopicMiddleware);

$router->post('/section', [Controller::class, 'addSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->put('/section/{id:int}', [Controller::class, 'updateSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->delete('/section/{id:int}', [Controller::class, 'deleteSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->put('/ban/{id:int}', [Controller::class, 'ban'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerUserMiddleware);
$router->delete('/ban/{id:int}', [Controller::class, 'unban'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerUserMiddleware);

$router->get('/user/register', [AuthController::class, 'registerForm']);
$router->post('/user/register', [AuthController::class, 'register'])
    ->addMiddleware($rateLimiter5in600Middleware, StdMiddleware::RATE_LIMITER->value);
$router->post('/user/login', [AuthController::class, 'auth']);
$router->post('/user/logout', [AuthController::class, 'logout']);
$router->put('/user/pass', [AuthController::class, 'changePassword']);
$router->get('/user/pass', [AuthController::class, 'passwordForm']);
$router->get('/user/profile', [AuthController::class, 'profileForm']);
$router->get(
    '/[{category:slug}[/{sub:slug}]]',
    static function (ServiceContainer $container, HttpRequest $request) {
        /** @todo доработать make контейнера для массива */
        /** @var Controller $controller */
        $controller = $container->make(Controller::class);
        $params = $container->getParameterResolver()->resolveForCallable(
            [Controller::class, 'index'],
            [
                'category' => $request->props->getString('category', ''),
                'sub' => $request->props->getString('sub', ''),
            ],
        );

        return $controller->index(...$params);
    },
);
$router->get(
    '/{category:slug}/{sub:slug}/{topicId:int}',
    static function (ServiceContainer $container, HttpRequest $request) {
        /** @todo доработать make контейнера для массива */
        /** @var Controller $controller */
        $controller = $container->make(Controller::class);
        $params = $container->getParameterResolver()->resolveForCallable(
            [Controller::class, 'topic'],
            [
                'category' => $request->props->getString('category', ''),
                'sub' => $request->props->getString('sub', ''),
                'topicId' => $request->props->getInt('topicId', 0),
            ],
        );

        return $controller->topic(...$params);
    },
);

$router->get(
    '/{*}',
    static fn(string $path, ResponseBuilder $builder) => $builder->makeDefault()->setStatus(
        ResponseStatus::NOT_FOUND,
    )->setBody('Not found'),
);

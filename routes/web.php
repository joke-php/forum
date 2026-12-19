<?php

declare(strict_types=1);

use Vasoft\Joke\Auth\AuthMiddleware;
use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Auth\Rights\RightsChecker;
use Vasoft\Joke\Container\ServiceContainer;
use Vasoft\Joke\Contract\Http\RateLimiter\ClientIdentifierInterface;
use Vasoft\Joke\Contract\Http\RateLimiter\StorageInterface;
use Vasoft\Joke\Forum\Auth\AuthController;
use Vasoft\Joke\Forum\ForumAvatarController;
use Vasoft\Joke\Forum\PublicationQuotaMiddleware;
use Vasoft\Joke\Forum\PublicationRateLimiterMiddleware;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Csrf\CsrfMiddleware;
use Vasoft\Joke\Forum\Legal\ClientIp;
use Vasoft\Joke\Http\RateLimiter\RateLimiterConfig;
use Vasoft\Joke\Http\RateLimiter\RateLimiterMiddleware;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Middleware\StdMiddleware;
use Vasoft\Joke\Routing\Router;
use Vasoft\Joke\Support\FileSystem;

/** @todo временное решение для удобства */
$controllerClass = require dirname(__DIR__) . '/bootstrap/forum-controller.php';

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
$rateLimiterMiddleware = static fn(
    StorageInterface $storage,
    RateLimiterConfig $config,
    ResponseBuilder $builder,
    string $name,
    int $limit,
    int $window,
    ?ClientIdentifierInterface $identifier = null,
) => new RateLimiterMiddleware(
    $storage,
    new readonly class ($name, $identifier ?? new ClientIp()) implements ClientIdentifierInterface {
        public function __construct(private string $name, private ClientIdentifierInterface $identifier) {}

        public function identify(HttpRequest $request): string
        {
            $clientId = $this->identifier->identify($request) ?? 'ip:invalid';

            return $clientId . '#' . $this->name;
        }
    },
    $config,
    $builder,
    limit: $limit,
    window: $window,
);
$rateLimiterUserMiddleware = static fn(
    StorageInterface $storage,
    RateLimiterConfig $config,
    ResponseBuilder $builder,
    AuthService $authService,
    string $name,
    int $limit,
    int $window,
) => new PublicationRateLimiterMiddleware(
    $storage,
    new readonly class ($authService, $name) implements ClientIdentifierInterface {
        public function __construct(private AuthService $authService, private string $name) {}

        public function identify(HttpRequest $request): ?string
        {
            $user = $this->authService->getUser();

            return $user->authorized && null !== $user->id
                ? $this->name . ':user:' . $user->id
                : null;
        }
    },
    $config,
    $builder,
    publicationLimit: $limit,
    window: $window,
);

/**
 * @var Router $router
 */
$router->get(
    path: '/avatar/{nickname}',
    handler: ForumAvatarController::class,
    name: 'avatar.generate',
)
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
    ) => $rateLimiterMiddleware(
        $storage,
        $config,
        $builder,
        'avatar',
        100,
        30,
    ), StdMiddleware::RATE_LIMITER->value);
$router->post('/message', [$controllerClass, 'addMessage'])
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
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
        AuthService $authService,
    ) => $rateLimiterUserMiddleware(
        $storage,
        $config,
        $builder,
        $authService,
        'message.add',
        2,
        60,
    ), StdMiddleware::RATE_LIMITER->value)
    ->addMiddleware(static fn(
        FileSystem $files,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
        AuthService $authService,
    ) => new PublicationQuotaMiddleware(
        $files,
        $authService,
        $config,
        $builder,
        'message.add.monthly',
        100,
    ), StdMiddleware::RATE_LIMITER->value . '_monthly');
$router->put('/message', [$controllerClass, 'updateMessage'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerMiddleware);
$router->delete('/message/{id:int}', [$controllerClass, 'deleteMessage'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerMiddleware);

$router->post('/topic', [$controllerClass, 'addTopic'])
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
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
        AuthService $authService,
    ) => $rateLimiterUserMiddleware(
        $storage,
        $config,
        $builder,
        $authService,
        'topic.add',
        2,
        60,
    ), StdMiddleware::RATE_LIMITER->value)
    ->addMiddleware(static fn(
        FileSystem $files,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
        AuthService $authService,
    ) => new PublicationQuotaMiddleware(
        $files,
        $authService,
        $config,
        $builder,
        'topic.add.monthly',
        10,
    ), StdMiddleware::RATE_LIMITER->value . '_monthly');

$router->put('/topic/{topicId:int}', [$controllerClass, 'updateTopic'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerTopicMiddleware);
$router->delete('/topic/{id:int}', [$controllerClass, 'deleteTopic'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerTopicMiddleware);

$router->post('/section', [$controllerClass, 'addSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->put('/section/{id:int}', [$controllerClass, 'updateSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->delete('/section/{id:int}', [$controllerClass, 'deleteSection'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerSectionMiddleware);
$router->put('/ban/{id:int}', [$controllerClass, 'ban'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerUserMiddleware);
$router->delete('/ban/{id:int}', [$controllerClass, 'unban'])
    ->setDefaultResponseClass(JsonResponse::class)
    ->addMiddleware($managerUserMiddleware);

$router->get('/legal', [AuthController::class, 'documents']);
$router->get('/legal/{kind}/versions', [AuthController::class, 'documentVersions']);
$router->get('/legal/{code}', [AuthController::class, 'document']);
$router->get('/user/forgot-password', [AuthController::class, 'forgotPasswordForm']);
$router->post('/user/forgot-password', [AuthController::class, 'forgotPassword'])->addMiddleware(CsrfMiddleware::class);
$router->get('/user/reset-password', [AuthController::class, 'resetPasswordForm']);
$router->post('/user/reset-password', [AuthController::class, 'resetPassword'])->addMiddleware(CsrfMiddleware::class);
$router->get('/user/activate', [AuthController::class, 'activationForm']);
$router->post('/user/activate', [AuthController::class, 'activate'])
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
    ) => $rateLimiterMiddleware(
        $storage,
        $config,
        $builder,
        'activate',
        5,
        600,
    ), StdMiddleware::RATE_LIMITER->value);
$router->get('/user/register', [AuthController::class, 'registerForm']);
$router->post('/user/register', [AuthController::class, 'register'])
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
    ) => $rateLimiterMiddleware(
        $storage,
        $config,
        $builder,
        'register',
        5,
        600,
    ), StdMiddleware::RATE_LIMITER->value);
$router->post('/user/login', [AuthController::class, 'auth'])
    ->addMiddleware(static fn(
        StorageInterface $storage,
        RateLimiterConfig $config,
        ResponseBuilder $builder,
    ) => $rateLimiterMiddleware(
        $storage,
        $config,
        $builder,
        'login',
        20,
        600,
        new ClientIp(false),
    ), StdMiddleware::RATE_LIMITER->value);

$router->post('/user/logout', [AuthController::class, 'logout']);
$router->put('/user/pass', [AuthController::class, 'changePassword']);
$router->get('/user/pass', [AuthController::class, 'passwordForm']);
$router->get('/user/profile', [AuthController::class, 'profileForm']);
$router->get(
    '/[{category:slug}[/{sub:slug}]]',
    static function (ServiceContainer $container, HttpRequest $request) use ($controllerClass) {
        /** @todo доработать make контейнера для массива */
        $controller = $container->make($controllerClass);
        $params = $container->getParameterResolver()->resolveForCallable(
            [$controllerClass, 'index'],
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
    static function (ServiceContainer $container, HttpRequest $request) use ($controllerClass) {
        /** @todo доработать make контейнера для массива */
        $controller = $container->make($controllerClass);
        $params = $container->getParameterResolver()->resolveForCallable(
            [$controllerClass, 'topic'],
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

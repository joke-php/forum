<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Container\Exceptions\ContainerException;
use Vasoft\Joke\Container\Exceptions\ParameterResolveException;
use Vasoft\Joke\Container\Exceptions\ServiceNotFoundException;
use Vasoft\Joke\Container\ServiceContainer;
use Vasoft\Joke\Exceptions\ConversionException;
use Vasoft\Joke\Forum\Auth\Base\CookieAuthenticator;
use Vasoft\Joke\Forum\Auth\Base\SessionAuthenticator;
use Vasoft\Joke\Forum\Legal\DocumentCatalog;
use Vasoft\Joke\Forum\Legal\ClientIp;
use Vasoft\Joke\Forum\Legal\FormKey;
use Vasoft\Joke\Forum\Legal\RegistrationService;
use Vasoft\Joke\Http\Csrf\CsrfTokenManager;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\RedirectResponse;
use Vasoft\Joke\Http\Response\Response;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Templator\TemplatedResponse;
use Vasoft\Joke\Forum\Legal\DeliveryService;

class AuthController
{
    public function __construct(private readonly CsrfTokenManager $tokenManager, private readonly DocumentCatalog $catalog) {}

    public function register(HttpRequest $request, ResponseBuilder $builder, RegistrationService $service): Response
    {
        $email = $nickname = '';

        try {
            $input = FormKey::parse(
                (string) file_get_contents('php://input'),
                ['csrf_token', 'email', 'nickname', 'request_key', 'release_id', 'accept_rules', 'grant_account'],
            );
            $email = $input['email'] ?? '';
            $nickname = $input['nickname'] ?? '';
            $form = FormKey::check($request, 'register', $input);
            $service->register($email, $nickname, $form, array_intersect_key($input, array_flip(['accept_rules', 'grant_account'])));
        } catch (\Throwable $e) {
            $message = match ($e instanceof \DomainException ? $e->getMessage() : '') {
                'decision_required','invalid_decision' => 'Отдельно подтвердите правила и согласие.',
                'release_changed' => 'Документы изменились. Прочитайте новые редакции.',
                'request_expired' => 'Форма устарела. Повторите отправку.',
                'already_processed' => 'Эта форма уже обработана.',
                default => 'Регистрация не выполнена. Проверьте адрес и ник или повторите позже.',
            };
            $page = $this->registrationPage($builder, $request, [$message], $email, $nickname);
            $duplicate = $e->getPrevious() instanceof \PDOException && ($e->getPrevious()->errorInfo[1] ?? null) === 1062;

            return $page->setStatus($duplicate || $e instanceof \DomainException ? ResponseStatus::BAD_REQUEST : ResponseStatus::INTERNAL_SERVER_ERROR);
        }
        $request->session->set('forum_registration_success', '1');

        $response = new RedirectResponse($builder->makeDefault()->cookies, '/user/register', ResponseStatus::SEE_OTHER);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function documents(ResponseBuilder $builder, HttpRequest $request): TemplatedResponse
    {
        $response = $this->legalResponse($builder, $request, 'Документы форума');
        $release = [];

        try {
            $release = $this->catalog->current();
        } catch (\Throwable) {
            $response->setStatus(ResponseStatus::INTERNAL_SERVER_ERROR);
        }

        return $response->show('pages/forum-documents.php', $this->legalContext() + [
            'documentsConfig' => ['release' => $release, 'compact' => false],
        ], 0);
    }

    public function documentVersions(string $kind, ResponseBuilder $builder, HttpRequest $request): TemplatedResponse
    {
        $response = $this->legalResponse($builder, $request, 'История редакций');
        $versions = [];
        $error = '';

        try {
            $versions = $this->catalog->versions($kind);
        } catch (\DomainException) {
            $response->setStatus(ResponseStatus::NOT_FOUND);
            $error = 'Документ не найден.';
        } catch (\Throwable) {
            $response->setStatus(ResponseStatus::INTERNAL_SERVER_ERROR);
            $error = 'Документы временно недоступны.';
        }

        return $response->show('pages/forum-document-versions.php', $this->legalContext() + [
            'documentVersionsConfig' => compact('kind', 'versions', 'error'),
        ], 0);
    }

    public function document(string $code, ResponseBuilder $builder, HttpRequest $request): TemplatedResponse
    {
        $response = $this->legalResponse($builder, $request, 'Документ недоступен');
        $document = [];
        $currentCode = '';
        $error = '';

        try {
            if (in_array($code, ['rules', 'consent', 'privacy'], true)) {
                $release = $this->catalog->current();
                $currentCode = $release[$code]['code'];
                $code = $currentCode;
                $document = $this->catalog->byCode($code);
            } else {
                $document = $this->catalog->byCode($code);
                $release = $this->catalog->current();
                $currentCode = $release[$document['kind']]['code'];
            }
        } catch (\DomainException) {
            $response->setStatus(ResponseStatus::NOT_FOUND);
            $error = 'Документ не найден. Проверьте ссылку.';
        } catch (\Throwable) {
            $response->setStatus(ResponseStatus::INTERNAL_SERVER_ERROR);
            $error = 'Документ временно недоступен. Попробуйте открыть его позже.';
        }
        $response->builder->setTitle($document['title'] ?? 'Документ недоступен');

        return $response->show('pages/forum-document.php', $this->legalContext() + [
            'documentConfig' => compact('document', 'currentCode', 'error'),
        ], 0);
    }

    private function legalResponse(ResponseBuilder $builder, HttpRequest $request, string $title): TemplatedResponse
    {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));
        $response->builder->setTitle($title);

        return $response;
    }

    private function legalContext(): array
    {
        return [
            'notFirstLevel' => true,
            'userMenuConfig' => ['id' => 'user'],
            'sectionMenuConfig' => ['id' => 'sections'],
            'breadcrumbConfig' => ['id' => 'breadcrumb'],
        ];
    }

    /** Показывает форму запроса ссылки. */
    public function forgotPasswordForm(HttpRequest $request, ResponseBuilder $builder): Response
    {
        return $this->passwordResetGet($request, $builder, 'request');
    }

    /** Показывает форму смены пароля. */
    public function resetPasswordForm(HttpRequest $request, ResponseBuilder $builder): Response
    {
        return $this->passwordResetGet($request, $builder, 'reset');
    }

    private function passwordResetGet(HttpRequest $request, ResponseBuilder $builder, string $mode): Response
    {
        $key = 'forum_password_' . $mode . '_success';
        $success = '1' === $request->session->getString($key, '');
        $request->session->unset($key);

        return $this->passwordResetPage($request, $builder, $mode, $success);
    }

    /** Принимает адрес для восстановления без раскрытия наличия аккаунта. */
    public function forgotPassword(HttpRequest $request, ResponseBuilder $builder, PasswordResetLimiter $limiter, PasswordResetService $service): Response
    {
        return $this->passwordResetPost($request, $builder, $limiter, $service, 'request');
    }

    /** Принимает одноразовый код и новый пароль. */
    public function resetPassword(HttpRequest $request, ResponseBuilder $builder, PasswordResetLimiter $limiter, PasswordResetService $service): Response
    {
        return $this->passwordResetPost($request, $builder, $limiter, $service, 'reset');
    }

    private function passwordResetPost(HttpRequest $request, ResponseBuilder $builder, PasswordResetLimiter $limiter, PasswordResetService $service, string $mode): Response
    {
        try {
            $retry = $limiter->consume('ip:' . $mode, (new ClientIp(false))->identify($request), 5, 600);
            if ($retry > 0) {
                $response = $this->passwordResetPage($request, $builder, $mode, false, ['Слишком много попыток. Попробуйте позже.']);
                $response->headers->set('Retry-After', (string) $retry);

                return $response->setStatus(ResponseStatus::TOO_MANY_REQUESTS);
            }
            $fields = 'request' === $mode ? ['email', 'csrf_token'] : ['token', 'password', 'confirm', 'csrf_token'];
            $input = FormKey::parse((string) file_get_contents('php://input'), $fields);
            if (!isset($input['csrf_token']) || !hash_equals($this->tokenManager->getServerToken($request), trim($input['csrf_token']))) {
                return $this->passwordResetPage($request, $builder, $mode, false, ['Не удалось проверить защиту формы. Обновите страницу.'])->setStatus(ResponseStatus::FORBIDDEN);
            }
            if ('request' === $mode) {
                $service->request($input['email'] ?? '');
            } else {
                $service->reset($input['token'] ?? '', $input['password'] ?? '', $input['confirm'] ?? '');
            }
        } catch (\DomainException $error) {
            $message = match ($error->getMessage()) {
                'invalid_email' => 'Укажите корректный адрес электронной почты.',
                'invalid_password' => 'Пароли должны совпадать, содержать от 6 до 1024 символов и не начинаться или заканчиваться пробелом. Если пароль не принят, выберите более короткий. Откройте ссылку из письма заново или введите код вручную.',
                default => 'Ссылка недействительна или срок её действия истёк. Запросите новую ссылку.',
            };

            return $this->passwordResetPage($request, $builder, $mode, false, [$message])->setStatus(ResponseStatus::BAD_REQUEST);
        } catch (\Throwable) {
            return $this->passwordResetPage($request, $builder, $mode, false, ['Сервис временно недоступен. Попробуйте позже.'])->setStatus(ResponseStatus::INTERNAL_SERVER_ERROR);
        }
        $request->session->set('forum_password_' . $mode . '_success', '1');
        $path = 'request' === $mode ? '/user/forgot-password' : '/user/reset-password';
        $response = new RedirectResponse($builder->makeDefault()->cookies, $path, ResponseStatus::SEE_OTHER);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function passwordResetPage(HttpRequest $request, ResponseBuilder $builder, string $mode, bool $success, array $errors = []): TemplatedResponse
    {
        $response = $this->legalResponse($builder, $request, 'request' === $mode ? 'Восстановление пароля' : 'Новый пароль');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response->show('pages/forum-password-reset.php', $this->legalContext() + [
            'passwordResetConfig' => compact('mode', 'success', 'errors'),
        ], 0);
    }

    public function activationForm(ResponseBuilder $builder, HttpRequest $request): Response
    {
        $success = '1' === $request->session->getString('forum_activation_success', '');
        $request->session->unset('forum_activation_success');

        return $this->activationPage($builder, $request, $success);
    }

    private function activationPage(ResponseBuilder $builder, HttpRequest $request, bool $success, bool $error = false): TemplatedResponse
    {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->builder->setTitle($success ? 'Аккаунт активирован' : 'Установка пароля');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));

        return $response->show('pages/forum-activate.php', [
            'activateConfig' => compact('success', 'error'),
            'notFirstLevel' => true,
            'userMenuConfig' => ['id' => 'user'],
            'sectionMenuConfig' => ['id' => 'sections'],
            'breadcrumbConfig' => ['id' => 'breadcrumb'],
        ], 0);
    }

    public function activate(HttpRequest $request, ResponseBuilder $builder, DeliveryService $delivery): Response
    {
        try {
            $input = FormKey::parse((string) file_get_contents('php://input'), ['password', 'token', 'csrf_token']);
            $delivery->activate($input['token'] ?? '', $input['password'] ?? '');
        } catch (\Throwable) {
            return $this->activationPage($builder, $request, false, true)->setStatus(ResponseStatus::BAD_REQUEST);
        }
        $request->session->set('forum_activation_success', '1');
        $response = new RedirectResponse($builder->makeDefault()->cookies, '/user/activate', ResponseStatus::SEE_OTHER);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function registerForm(ResponseBuilder $builder, HttpRequest $request): TemplatedResponse
    {
        $success = '1' === $request->session->getString('forum_registration_success', '');
        $request->session->unset('forum_registration_success');

        return $this->registrationPage($builder, $request, [], '', '', $success);
    }

    private function registrationPage(
        ResponseBuilder $builder,
        HttpRequest $request,
        array $errors,
        string $email,
        string $nickname,
        bool $success = false,
    ): TemplatedResponse {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->builder->setTitle('Регистрация нового пользователя');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));
        $response->headers->set('Cache-Control', 'private, no-store');
        $release = [];
        if (!$success) {
            try {
                $release = $this->catalog->current();
            } catch (\Throwable) {
                $errors[] = 'Регистрация временно недоступна.';
                $response->setStatus(ResponseStatus::INTERNAL_SERVER_ERROR);
            }
        }

        return $response->show('pages/forum-register.php', [
            'notFirstLevel' => false,
            'sectionMenuConfig' => ['id' => 'sections'],
            'userMenuConfig' => ['id' => 'user'],
            'breadcrumbConfig' => ['id' => 'breadcrumb'],
            'categories' => [],
            'registerConfig' => [
                'release' => $release,
                'request_key' => $release ? FormKey::issue($request, 'register', (string) $release['id']) : '',
                'errors' => $errors, 'email' => $email, 'nickname' => $nickname,
                'success' => $success, 'showForm' => (bool) $release,
            ],
        ], 0);
    }

    public function profileForm(
        ResponseBuilder $builder,
        HttpRequest $request,
        ForumUserRepository $repo,
        AuthService $authService,
    ): TemplatedResponse {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->builder->setTitle('Профиль пользователя');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));
        $user = $authService->getUser();
        $userData = false;
        $data = $user->id && !$user->data->getBool('restricted', true) ? $repo->getUserData((int) $user->id) : false;
        if (false !== $data) {
            $userData = [
                'nickname' => $data['nickname'],
                'email' => $data['email'],
                'status' => 'Активен',
            ];
            if (!empty($data['blocked_to'])) {
                $blockedTo = \DateTime::createFromFormat('Y-m-d H:i:s', $data['blocked_to']);
                $now = new \DateTime();

                if (false !== $blockedTo && $blockedTo > $now) {
                    $userData['status'] = 'Заблокирован до ' . $blockedTo->format('d.m.Y H:i');
                }
            }
        }


        return $response->show(
            'pages/forum-profile.php',
            [
                'sectionMenuConfig' => ['id' => 'sections'],
                'userMenuConfig' => ['id' => 'user'],
                'breadcrumbConfig' => ['id' => 'breadcrumb'],
                'categories' => [], // Data::getCategories(),
                'message' => '',
                'errors' => [],
                'userExists' => false !== $userData,
                'user' => $userData,
            ],
            0, // ttl: без кэша, удобно на время разработки
        );
    }

    public function passwordForm(
        ResponseBuilder $builder,
        HttpRequest $request,
    ): TemplatedResponse {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->builder->setTitle('Замена пароля');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));

        return $response->show(
            'pages/forum-password-change.php',
            [
                'sectionMenuConfig' => ['id' => 'sections'],
                'userMenuConfig' => ['id' => 'user'],
                'breadcrumbConfig' => ['id' => 'breadcrumb'],
                'categories' => [], // Data::getCategories(),
                'message' => '',
                'errors' => [],
                'script' => './js/pass-change.js',
            ],
            0, // ttl: без кэша, удобно на время разработки
        );
    }

    public function logout(
        HttpRequest $request,
        ResponseBuilder $builder,
        CookieAuthenticator $cookieAuthenticator,
        CsrfTokenManager $csrfTokenManager,
    ): JsonResponse {
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $cookieAuthenticator->revokeCurrent($response);
        $request->session->set(SessionAuthenticator::VAR_USER_DATA, '');
        $request->session->unset(SessionAuthenticator::VAR_AUTH_VERSION);
        $request->session->unset('legal_forms');
        $csrfTokenManager->reset($request, $response);

        return $response;
    }

    /**
     * Обрабатывает запрос на авторизацию пользователя.
     *
     * Проверяет учетные данные (email/password) через репозиторий пользователей.
     * При успешной аутентификации устанавливает сессию.
     * Если указан флаг 'remember', дополнительно сохраняет куку с токеном авторизации.
     *
     * @param HttpRequest         $request   Текущий HTTP-запрос с данными формы
     * @param ResponseBuilder     $builder   Фабрика для создания ответов
     * @param ForumUserRepository $userRepo  Репозиторий пользователей для записи даты посещения
     * @param ServiceContainer    $container DI-контейнер для получения зависимостей (например, CookieAuthenticator)
     * @param LoginAttemptLimiter $attempts  Проверка пароля с ограничением попыток на логин
     *
     * @return JsonResponse JSON-ответ со статусом операции и списком ошибок (если есть)
     *
     * @throws ContainerException        Если произошла общая ошибка контейнера
     * @throws ParameterResolveException Если не удалось разрешить параметры зависимостей
     * @throws ServiceNotFoundException  Если сервис (например, CookieAuthenticator) не зарегистрирован
     * @throws ConversionException       Если возникла ошибка конвертации данных (редко, зависит от реализации)
     */
    public function auth(
        HttpRequest $request,
        ResponseBuilder $builder,
        ForumUserRepository $userRepo,
        ServiceContainer $container,
        LoginAttemptLimiter $attempts,
    ): JsonResponse {
        $email = trim(strip_tags($request->post->getString('login', '')));
        $password = $request->post->getString('password', '');
        $remember = trim(strip_tags($request->post->getString('remember', '')));
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);

        $errors = [];
        if (empty($email) || empty($password)) {
            $errors[] = 'Все поля обязательны';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Введен не корректны адрес электронной почты';
        }
        if ([] === $errors) {
            ['user' => $user, 'retryAfter' => $retryAfter] = $attempts->verify($email, $password);
            if ($retryAfter > 0) {
                $response->setStatus(ResponseStatus::TOO_MANY_REQUESTS);
                $response->headers->set('Retry-After', $retryAfter);
                $errors[] = 'Слишком много попыток входа. Попробуйте позже.';
            } elseif (null === $user) {
                $errors[] = 'Пользователь с таким именем и паролем не существует';
            } else {
                if (!$request->session->isStarted() || !session_regenerate_id(true)) {
                    throw new \RuntimeException('Не удалось обновить сессию');
                }
                $request->session->set(SessionAuthenticator::VAR_USER_DATA, $user->id);
                $authVersion = $user->data->getInt('auth_version', 0);
                $request->session->set(SessionAuthenticator::VAR_AUTH_VERSION, $authVersion);
                if ('ok' === $remember) {
                    /** @var CookieAuthenticator $authenticator */
                    $authenticator = $container->make(CookieAuthenticator::class);
                    $authenticator->save($user, $response, $authVersion);
                }
                $user->data->set('authenticated_auth_version', $authVersion);
                $userRepo->setVisit($user);
            }
        }

        $response->setBody([
            'email' => $email,
            'errors' => $errors,
        ]);

        return $response;
    }

    public function changePassword(
        HttpRequest $request,
        ResponseBuilder $builder,
        ForumUserRepository $userRepo,
        AuthService $authService,
        CookieAuthenticator $cookieAuthenticator,
    ): JsonResponse {
        $password = trim($request->json['password'] ?? '');
        $passwordConfirmation = trim($request->json['confirm'] ?? '');
        $errors = [];
        // @todo В настройки
        if (strlen($password) < 6) {
            $errors[] = 'Пароль должен быть не менее 6 символов';
        } elseif ($password !== $passwordConfirmation) {
            $errors[] = 'Пароль и подтверждение не совпадают';
        }
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $message = '';
        $user = $authService->getUser();
        if (!$user->authorized || null === $user->id || !$user->data->has('authenticated_auth_version')) {
            $errors[] = 'Необходима авторизация';
        } elseif ([] === $errors) {
            $authVersion = $user->data->getInt('authenticated_auth_version', 0);
            $cookieUser = $cookieAuthenticator->authenticate();
            $rememberCurrent = null !== $cookieUser
                && (string) $cookieUser->id === (string) $user->id
                && $cookieUser->data->getInt('authenticated_auth_version', 0) === $authVersion;
            if (!$userRepo->updatePassword($user, $password, $authVersion)) {
                $errors[] = 'Ошибка обновления пароля';
            } else {
                $newVersion = $authVersion + 1;
                if ($rememberCurrent) {
                    $cookieAuthenticator->save($user, $response, $newVersion);
                }
                if (!$request->session->isStarted() || !session_regenerate_id(true)) {
                    throw new \RuntimeException('Не удалось обновить сессию');
                }
                $request->session->set(SessionAuthenticator::VAR_USER_DATA, $user->id);
                $request->session->set(SessionAuthenticator::VAR_AUTH_VERSION, $newVersion);
                $message = 'Пароль изменен';
            }
        }
        $response->setBody([
            'success' => [] === $errors,
            'message' => '' === $message ? implode('<br>', $errors) : $message,
        ]);

        return $response;
    }
}

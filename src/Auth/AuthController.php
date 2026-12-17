<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Random\RandomException;
use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Config\Environment;
use Vasoft\Joke\Config\Exceptions\ConfigException;
use Vasoft\Joke\Container\Exceptions\ContainerException;
use Vasoft\Joke\Container\Exceptions\ParameterResolveException;
use Vasoft\Joke\Container\Exceptions\ServiceNotFoundException;
use Vasoft\Joke\Container\ServiceContainer;
use Vasoft\Joke\Contract\Mail\TransportInterface;
use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Db\Sql\Exceptions\ConnectionException;
use Vasoft\Joke\Db\Sql\Exceptions\QueryException;
use Vasoft\Joke\Db\Sql\Exceptions\TransactionException;
use Vasoft\Joke\Exceptions\ConversionException;
use Vasoft\Joke\Exceptions\FileSystemException;
use Vasoft\Joke\Forum\Auth\Base\ConsentRepository;
use Vasoft\Joke\Forum\Auth\Base\CookieAuthenticator;
use Vasoft\Joke\Forum\Auth\Base\SessionAuthenticator;
use Vasoft\Joke\Http\Csrf\CsrfTokenManager;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Mail\Address;
use Vasoft\Joke\Mail\Email;
use Vasoft\Joke\Mail\MailException;
use Vasoft\Joke\Templator\Exceptions\TemplatorException;
use Vasoft\Joke\Templator\TemplatedResponse;

/**
 * Контроллер аутентификации пользователей.
 *
 * Обрабатывает запросы на регистрацию новых пользователей, включая валидацию данных,
 * создание учетной записи, сохранение согласия и отправку подтверждающего письма.
 */
class AuthController
{
    public function __construct(private readonly CsrfTokenManager $tokenManager) { }

    /**
     * Генерирует случайную часть пароля из 4 символов.
     *
     * Использует криптографически стойкий генератор случайных чисел
     * для создания подстроки из буквенно-цифровых символов.
     *
     * @return string Случайная строка из 4 символов
     *
     * @throws RandomException При ошибке генерации случайного числа
     *
     * @todo Перенести в PasswordHasher
     */
    private function getPasswordPart(): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $password = '';
        $max = strlen($characters) - 1;

        for ($i = 0; $i < 4; ++$i) {
            $password .= $characters[random_int(0, $max)];
        }

        return $password;
    }

    /**
     * Генерирует случайный пароль формата XXXX-XXXX-XXXX.
     *
     * Создает пароль из трех частей по 4 символа, разделенных дефисом.
     *
     * @return string Сгенерированный пароль
     *
     * @throws RandomException При ошибке генерации случайного числа
     *
     * @todo Перенести в PasswordHasher
     */
    private function getPassword(): string
    {
        return implode('-', [
            $this->getPasswordPart(),
            $this->getPasswordPart(),
            $this->getPasswordPart(),
        ]);
    }

    /**
     * Обрабатывает регистрацию нового пользователя.
     *
     * Выполняет валидацию входных данных (email и nickname), проверяет уникальность,
     * генерирует временный пароль, создает запись пользователя, сохраняет согласие
     * и отправляет письмо с данными для входа. Все операции выполняются в транзакции.
     *
     * @param HttpRequest         $request           HTTP-запрос с данными формы
     * @param ResponseBuilder     $builder           Билдер ответов
     * @param ConnectionManager   $connections       Менеджер подключений к БД
     * @param ForumUserRepository $repository        Репозиторий пользователей форума
     * @param TransportInterface  $emailTransport    Транспорт для отправки email
     * @param Environment         $env               Окружение с конфигурацией
     * @param ConsentRepository   $consentRepository Репозиторий согласий
     *
     * @return TemplatedResponse Ответ с шаблоном страницы регистрации
     *
     * @throws ConfigException           При ошибках конфигурации
     * @throws ConnectionException       При ошибках соединения с БД
     * @throws ContainerException        При ошибках контейнера
     * @throws ConversionException       При ошибках преобразования типов
     * @throws MailException             При ошибках отправки email
     * @throws ParameterResolveException При ошибках связывания параметров
     * @throws QueryException            При ошибках выполнения запросов
     * @throws RandomException           Ошибка генерации пароля
     * @throws ServiceNotFoundException  При отсутствии сервиса в контейнере
     * @throws TransactionException      При ошибках транзакции
     *
     * @todo Шаблоны писем
     * @todo реализовать систему валидаторов и нормализаторов
     */
    public function register(
        HttpRequest $request,
        ResponseBuilder $builder,
        ConnectionManager $connections,
        ForumUserRepository $repository,
        TransportInterface $emailTransport,
        Environment $env,
        ConsentRepository $consentRepository,
    ): TemplatedResponse {
        /** @todo реализовать систему валидаторов и нормализаторов */
        $email = trim(strip_tags($request->post->getString('email', '')));
        $nickname = trim(strip_tags($request->post->getString('nickname', '')));
        $errors = [];
        if (empty($email) || empty($nickname)) {
            $errors[] = 'Все поля обязательны';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Введен не корректны адрес электронной почты';
        }

        $user = $repository->getByNicknameOrEmail($email, $nickname);
        if (null !== $user) {
            $errors[] = 'Пользователь с таким именем или ником существует';
        }
        if ([] === $errors) {
            $connection = $connections->connection();
            $connection->beginTransaction();

            /** @var JsonResponse $response */
            try {
                $password = $this->getPassword();
                $userId = $repository->add($email, $password, $nickname);
                if ($userId > 0) {
                    $consentRepository->add(
                        $request->server->getClientIp(),
                        $request->getPath(),
                        'register',
                        $userId,
                    );
                    $emailMessage = new Email(
                        from: new Address($env->getOrFail('FORUM_EMAIL_FROM', 'Не задан Email отправителя')),
                        to: [new Address($email)],
                        subject: 'Подтверждение регистрации',
                        html: <<<HTML
                            <h1>Добро пожаловать на форум</h1>
                            <p>Ваш пароль: <b>{$password}</b></p>
                            <p>После авторизации вы можете изменить пароль в личном кабинете.</p>
                            <p>Авторизуясь на сайте вы подтверждаете согласие с правилами форума.</p>
                            HTML,
                    );
                    $message = 'Пользователь зарегистрирован - вам на почту отправлено письмо с паролем.';
                    $emailTransport->send($emailMessage);
                } else {
                    $errors[] = 'Не удалось создать пользователя';
                }
                $connection->commit();
            } catch (\Exception $e) {
                if ($connection->transactionLevel > 0) {
                    $connection->rollBack();
                }

                throw $e;
            }
        }
        $response = $builder->makeDefault();
        $response->builder->setTitle('Регистрация нового пользователя');

        /**
         * @todo Общие сущности вынести в общий класс. Вероятно переопределить TemplatedResponse
         */
        return $response->show(
            'pages/forum-register.php',
            [
                'sectionMenuConfig' => ['id' => 'sections'],
                'userMenuConfig' => ['id' => 'user'],
                'breadcrumbConfig' => ['id' => 'breadcrumb'],
                'categories' => [], // Data::getCategories(),
                'errors' => $errors,
                'message' => $message ?? '',
                'nickname' => $nickname,
                'email' => $email,
            ],
            0, // ttl: без кэша, удобно на время разработки
        );
    }

    /**
     * Отображает форму регистрации нового пользователя.
     *
     * Возвращает страницу с формой регистрации без предварительной обработки данных.
     *
     * @param ResponseBuilder $builder Билдер ответов
     *
     * @return TemplatedResponse Ответ с шаблоном формы регистрации
     *
     * @throws ContainerException        При ошибках DI контейнера
     * @throws ConversionException       При ошибках приведения значений параметров конфигурации
     * @throws ParameterResolveException При ошибках связывания параметров
     * @throws ServiceNotFoundException  При отсутствии сервиса в контейнере
     * @throws FileSystemException       При ошибках файловой системы
     * @throws TemplatorException        При ошибках шаблонизатора
     */
    public function registerForm(
        ResponseBuilder $builder,
        HttpRequest $request,
    ): TemplatedResponse {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->builder->setTitle('Регистрация нового пользователя');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($request));

        return $response->show(
            'pages/forum-register.php',
            [
                'sectionMenuConfig' => ['id' => 'sections'],
                'userMenuConfig' => ['id' => 'user'],
                'breadcrumbConfig' => ['id' => 'breadcrumb'],
                'categories' => [], // Data::getCategories(),
                'message' => '',
                'errors' => [],
            ],
            0, // ttl: без кэша, удобно на время разработки
        );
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
        $data = $repo->getUserData($user->id);
        if ($data !== false) {
            $userData = [
              'nickname' => $data['nickname'],
              'email' => $data['email'],
              'status' => 'Активен',
            ];
            if (!empty($data['blocked_to'])) {
                $blockedTo = \DateTime::createFromFormat('Y-m-d H:i:s', $data['blocked_to']);
                $now = new \DateTime();

                if ($blockedTo !== false && $blockedTo > $now) {
                    $userData['status'] = 'Заблокирован до '.$blockedTo->format('d.m.Y H:i');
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
                'userExists' => $userData !== false,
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
        $password = trim(strip_tags($request->post->getString('password', '')));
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
                $request->session->set(SessionAuthenticator::VAR_USER_DATA, $user->id);
                $authVersion = $user->data->getInt('auth_version', 0);
                $request->session->set(SessionAuthenticator::VAR_AUTH_VERSION, $authVersion);
                if ('ok' === $remember) {
                    /** @var CookieAuthenticator $authenticator */
                    $authenticator = $container->make(CookieAuthenticator::class);
                    $authenticator->save($user, $response, $authVersion);
                }
                if ('' === $user->data->getString('last_visit', '')) {
                    // @todo Подтверждение соглашений
                    $userRepo->setVisit($user);
                }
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
            'message' => $message === '' ? implode('<br>',$errors) : $message,
        ]);

        return $response;
    }
}

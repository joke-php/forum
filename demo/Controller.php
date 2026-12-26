<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Demo;

use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Auth\Rights\RightsChecker;
use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Forum\Auth\ForumUserRepository;
use Vasoft\Joke\Forum\Legal\Actor;
use Vasoft\Joke\Forum\Legal\PublicationKey;
use Vasoft\Joke\Forum\Legal\PublicationService;
use Vasoft\Joke\Forum\Menu\Breadcrumb;
use Vasoft\Joke\Forum\Menu\MenuItem;
use Vasoft\Joke\Forum\Menu\MenuManager;
use Vasoft\Joke\Forum\Repository\MessageRepository;
use Vasoft\Joke\Forum\Repository\SectionRepository;
use Vasoft\Joke\Forum\Repository\TopicRepository;
use Vasoft\Joke\Http\Csrf\CsrfTokenManager;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Response\JsonResponse;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\Joke\Http\Response\ResponseStatus;
use Vasoft\Joke\Templator\TemplatedResponse;

/**
 * Демонстрационный контроллер форума. Формирует страницы и обрабатывает запросы участников и модераторов.
 * Маршруты и проверки доступа определены в routes/web.php.
 */
readonly class Controller
{
    private const int MIN_SECTION_NAME_LENGTH = 5;
    private const int MAX_SECTION_NAME_LENGTH = 100;

    private UserInterface $user;

    /**
     * Получает текущего пользователя из службы авторизации и сохраняет зависимости этого запроса.
     */
    public function __construct(
        private CsrfTokenManager $tokenManager,
        private HttpRequest $request,
        private RightsChecker $rightsChecker,
        private SectionRepository $sectionRepo,
        private TopicRepository $topicRepo,
        private MessageRepository $messageRepo,
        private MenuManager $menuManager,
        private PublicationService $publications,
        AuthService $authService,
    ) {
        $this->user = $authService->getUser();
    }

    /**
     * Проверяет право текущего пользователя в модуле форума.
     *
     * @param string $right код права без префикса модуля
     */
    private function userCan(string $right): bool
    {
        // @todo Роли, имя модуля в отдельный класс (enum)
        // @todo Сервис проверки прав форума
        return $this->rightsChecker->can($this->user, 'forum', $right);
    }

    /**
     * Показывает список тем всего форума, раздела или подраздела. Для неизвестного пути возвращает 404.
     *
     * @param string $category символьный код раздела или пустая строка для корня форума
     * @param string $sub      символьный код подраздела или пустая строка для всего раздела
     */
    public function index(ResponseBuilder $builder, string $category = '', string $sub = ''): TemplatedResponse
    {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->builder->setTitle('Форум');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($this->request));
        /** @var Breadcrumb $menu */
        $menu = $this->menuManager->get('breadcrumb');

        /**
         * @todo получить текущий роут и получить путь
         *        $route = $this->router->route('test');
         */
        $sectionInfo = false;
        $sectionId = null;
        if ('' !== $sub) {
            $sectionInfo = $this->sectionRepo->getSubSectionInfo($category, $sub);
            if (false === $sectionInfo) {
                return $response->setStatus(
                    ResponseStatus::NOT_FOUND,
                )->setBody('Not found');
            }
            $sectionUrl = '/' . $sectionInfo['parent_slug'] . '/' . $sectionInfo['slug'];
            $menu->register(new MenuItem('/' . $sectionInfo['parent_slug'], $sectionInfo['parent_name']));
            $menu->register(new MenuItem($sectionUrl, $sectionInfo['name'], enabled: false));
            $sectionId = (int) $sectionInfo['id'];
        } elseif ('' !== $category) {
            $sectionInfo = $this->sectionRepo->getSectionInfo($category);
            if (false === $sectionInfo) {
                return $response->setStatus(
                    ResponseStatus::NOT_FOUND,
                )->setBody('Not found');
            }
            $menu->register(new MenuItem('/' . $sectionInfo['slug'], $sectionInfo['name'], enabled: false));
            $sectionId = (int) $sectionInfo['id'];
        }
        $response->builder->setTitle($sectionInfo['name'] ?? 'Форум');
        $context = [
            'forumTopicsConfig' => [
                'sectionId' => $sectionId,
                'basePath' => $this->request->getPath(),
                'isSubsection' => '' !== $sub,
                'page' => $this->request->get->getInt('page', 1),
            ],
            'sectionMenuConfig' => ['id' => 'sections', 'context' => ['manager' => $this->userCan('section.manage')]],
            'userMenuConfig' => ['id' => 'user'],
            'breadcrumbConfig' => ['id' => 'breadcrumb'],
            'needHeader' => '' !== $category || '' !== $sub, // @todo Свойство респонза?
            'notFirstLevel' => null !== $sectionId,
        ];

        return $response->show(
            'pages/forum-index.php',
            $context,
            0, // ttl: без кэша, удобно на время разработки
        );
    }
    /**
     * Показывает сообщения видимой темы и формирует навигацию по её разделам.
     *
     * @param string $category символьный код раздела
     * @param string $sub      символьный код подраздела
     * @param int    $topicId  идентификатор темы в этом подразделе
     */
    public function topic(ResponseBuilder $builder, string $category, string $sub, int $topicId): TemplatedResponse
    {
        /** @var TemplatedResponse $response */
        $response = $builder->makeDefault();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->builder->setTitle('Форум');
        $response->builder->addMeta('csrf-token', $this->tokenManager->getServerToken($this->request));
        /** @var Breadcrumb $menu */
        $menu = $this->menuManager->get('breadcrumb');

        /**
         * @todo получить текущий роут и получить путь
         *        $route = $this->router->route('test');
         */
        $sectionInfo = $this->sectionRepo->getSubSectionInfo($category, $sub);
        if (false === $sectionInfo) {
            return $response->setStatus(
                ResponseStatus::NOT_FOUND,
            )->setBody('Not found');
        }

        $sectionId = (int) $sectionInfo['id'];
        $topicInfo = $this->topicRepo->getTopicInfo($sectionId, $topicId);
        if (false === $topicInfo) {
            return $response->setStatus(
                ResponseStatus::NOT_FOUND,
            )->setBody('Not found');
        }

        $sectionUrl = '/' . $sectionInfo['parent_slug'] . '/' . $sectionInfo['slug'];
        $path = $sectionUrl . '/' . $topicInfo['id'];
        $menu->register(new MenuItem('/' . $sectionInfo['parent_slug'], $sectionInfo['parent_name']));
        $menu->register(new MenuItem($sectionUrl, $sectionInfo['name']));
        $menu->register(new MenuItem($path, $topicInfo['name'], enabled: false));

        $response->builder->setTitle($topicInfo['name'] ?? 'Форум');

        $hasNewMessageButton = $this->userCan('message.add');

        $context = [
            'forumTopicConfig' => [
                'sectionId' => $sectionId,
                'topicId' => $topicId,
                'messageCount' => $topicInfo['messages'],
                'basePath' => $this->request->getPath(),
                'page' => $this->request->get->getInt('page', 1),
            ],
            'sectionMenuConfig' => ['id' => 'sections', 'context' => ['manager' => $this->userCan('section.manage')]],
            'userMenuConfig' => ['id' => 'user'],
            'breadcrumbConfig' => ['id' => 'breadcrumb'],
            'hasNewMessageButton' => $hasNewMessageButton,
            'needHeader' => '' !== $category || '' !== $sub, // @todo Свойство респонза?
            'notFirstLevel' => true,
        ];

        return $response->show(
            'pages/forum-topic.php',
            $context,
            0, // ttl: без кэша, удобно на время разработки
        );
    }

    /**
     * Убирает HTML-теги и крайние пробелы из названия или описания раздела.
     */
    private function normalizedMessage(string $message): string
    {
        return trim(strip_tags($message));
    }

    /** Добавляет ответ в тему, указанную в поле topicId формы. */
    public function addMessage(ResponseBuilder $builder, HttpRequest $request): JsonResponse
    {
        $input = $request->post->getAll();

        return $this->publish($builder, $input, fn(Actor $actor, PublicationKey $key) => $this->publications->reply($actor, $key, self::id($input['topicId'] ?? null), $input['message'] ?? ''));
    }

    /** Создаёт тему вместе с первым сообщением в выбранном подразделе. */
    public function addTopic(ResponseBuilder $builder, HttpRequest $request): JsonResponse
    {
        $input = $request->post->getAll();

        return $this->publish($builder, $input, fn(Actor $actor, PublicationKey $key) => $this->publications->createTopic(
            $actor,
            $key,
            self::id($input['sectionId'] ?? null),
            $input['subject'] ?? '',
            $input['message'] ?? '',
        ));
    }

    /** Сохраняет правку сообщения и отдельную служебную заметку модератора, если она передана. */
    public function updateMessage(ResponseBuilder $builder, HttpRequest $request): JsonResponse
    {
        $input = $request->json;

        return $this->publish($builder, $input, fn(Actor $actor, PublicationKey $key) => $this->publications->editBody(
            $actor,
            $key,
            self::id($input['messageId'] ?? null),
            self::id($input['expected_event_id'] ?? null),
            $input['message'] ?? '',
            $input['note'] ?? null,
        ));
    }

    /**
     * Меняет заголовок, если версия темы с момента открытия формы осталась прежней.
     *
     * @param int $topicId идентификатор темы из маршрута
     */
    public function updateTopic(ResponseBuilder $builder, HttpRequest $request, int $topicId): JsonResponse
    {
        $input = $request->json;

        return $this->publish($builder, $input, fn(Actor $actor, PublicationKey $key) => $this->publications->editTitle(
            $actor,
            $key,
            $topicId,
            self::id($input['expected_event_id'] ?? null),
            $input['subject'] ?? '',
        ));
    }

    /**
     * Принимает положительный идентификатор из формы или JSON без округления и приведения логических значений.
     *
     * @throws \DomainException если значение отсутствует или не является положительным целым числом
     */
    private static function id(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new \DomainException('invalid_material');
        }

        return (int) $value;
    }

    /**
     * Передаёт участника и ключ отправки обработчику маршрута, возвращает результат или безопасную ошибку.
     * CSRF проверяет middleware группы web. Права и текущую редакцию проверяет сервис внутри транзакции.
     *
     * @param array<string,mixed>                                $input данные формы или JSON, разобранные Joke
     * @param callable(Actor,PublicationKey):array<string,mixed> $save  операция публикации или правки
     */
    private function publish(ResponseBuilder $builder, array $input, callable $save): JsonResponse
    {
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->headers->set('Cache-Control', 'private, no-store');

        try {
            $actor = Actor::from($this->user);
            foreach (['request_key', 'release_id', 'subject', 'message', 'note'] as $field) {
                if (isset($input[$field]) && !is_string($input[$field])) {
                    throw new \DomainException('invalid_material');
                }
            }
            $key = new PublicationKey($input['request_key'] ?? '', $input['release_id'] ?? '');

            return $response->setBody($save($actor, $key));
        } catch (\Throwable $e) {
            $code = $e instanceof \DomainException ? $e->getMessage() : 'storage_error';
            $response->setStatus(match ($code) {
                'forbidden','renewal_required' => ResponseStatus::FORBIDDEN,
                'unauthorized' => ResponseStatus::UNAUTHORIZED,
                'storage_error' => ResponseStatus::INTERNAL_SERVER_ERROR,
                default => ResponseStatus::BAD_REQUEST,
            });

            return $response->setBody(['success' => false, 'code' => $code, 'message' => 'Не удалось сохранить материал. Проверьте данные и обновите страницу.']);
        }
    }

    /**
     * Удаляет доступное модератору сообщение по идентификатору из маршрута.
     */
    public function deleteMessage(ResponseBuilder $builder, HttpRequest $request, int $id): JsonResponse
    {
        $exists = $this->messageRepo->exists($id);
        $result = [
            'success' => false,
        ];

        if ($exists) {
            $this->messageRepo->deleteMessage($id);
            $result['success'] = true;
        } else {
            $result['message'] = 'Сообщение отсутствует.';
        }

        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Удаляет тему вместе с её сообщениями. История публикаций хранится отдельно.
     */
    public function deleteTopic(ResponseBuilder $builder, int $id): JsonResponse
    {
        $exists = $this->topicRepo->exists($id);
        $result = [
            'success' => false,
        ];

        if ($exists) {
            $result['success'] = $this->topicRepo->delete($id);
        } else {
            $result['message'] = 'Тема отсутствует.';
        }

        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Проверяет данные формы и создаёт раздел или подраздел указанного родителя.
     */
    public function addSection(ResponseBuilder $builder, HttpRequest $request): JsonResponse
    {
        $name = $request->post->getString('name', '');
        $slug = $request->post->getString('slug', '');
        $description = $request->post->getString('description', '');
        $parentId = $request->post->getInt('parentId', 0);
        $name = $this->normalizedMessage($name);
        $description = $this->normalizedMessage($description);
        $length = mb_strlen($name);
        $result = [
            'success' => true,
            'message' => '',
        ];
        $answers = [];

        if ($length < self::MIN_SECTION_NAME_LENGTH || $length > self::MAX_SECTION_NAME_LENGTH) {
            $result['success'] = false;
            $answers[]
                = $length < self::MIN_SECTION_NAME_LENGTH
                ? sprintf('Название раздела слишком короткое. Минимум %d символов.', self::MIN_SECTION_NAME_LENGTH)
                : sprintf('Название раздела слишком длинное. Максимум %d символов.', self::MAX_SECTION_NAME_LENGTH);
        }
        $slugLength = mb_strlen($name);
        if ($slugLength < self::MIN_SECTION_NAME_LENGTH || $slugLength > self::MAX_SECTION_NAME_LENGTH) {
            $result['success'] = false;
            $answers[]
                = $slugLength < self::MIN_SECTION_NAME_LENGTH
                ? sprintf('Символьный код слишком короткий. Минимум %d символов.', self::MIN_SECTION_NAME_LENGTH)
                : sprintf('Символьный код слишком длинный. Максимум %d символов.', self::MAX_SECTION_NAME_LENGTH);
        }
        if ($parentId > 0) {
            $section = $this->sectionRepo->getSectionInfoById($parentId, ['parent_id', 'slug']);
            if (false === $section || 0 !== (int) $section['parent_id']) {
                $result['success'] = false;
                $answers[] = 'Не корректный родительский раздел.';
            }
        }

        if ($result['success']) {
            try {
                $result['sectionId'] = $this->sectionRepo->add($parentId, $name, $slug, $description);
            } catch (\Throwable $e) {
                $result['success'] = false;
                $answers[] = 'Ошибка при добавлении раздела.';
                // @todo Сделать нормальную обработку ошибок. сейчас текст ошибки теряется
            }
        }
        if ([] !== $answers) {
            // @todo Сделать нормальный вывод ошибок
            $result['message'] = implode('<br>', $answers);
        }

        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Обновляет название, символьный код и описание раздела по данным JSON.
     */
    public function updateSection(ResponseBuilder $builder, HttpRequest $request, int $id): JsonResponse
    {
        $name = (string) ($request->json['name'] ?? '');
        $slug = (string) ($request->json['slug'] ?? '');
        $description = (string) ($request->json['description'] ?? '');
        $name = $this->normalizedMessage($name);
        $description = $this->normalizedMessage($description);

        $exists = $this->sectionRepo->exists($id);
        $result = [
            'success' => false,
        ];

        if ($exists) {
            $this->sectionRepo->update($id, [
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
            ]);
            $result['success'] = true;
        } else {
            $result['message'] = 'Раздел отсутствует.';
        }

        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Удаляет раздел по идентификатору из маршрута и формирует ответ для перехода к родителю.
     */
    public function deleteSection(ResponseBuilder $builder, int $id): JsonResponse
    {
        $exists = $this->sectionRepo->getSectionInfoById($id, ['parent_id']);
        $result = [
            'success' => false,
        ];

        if (false !== $exists) {
            $result['success'] = $this->sectionRepo->delete($id);
            $parent = $this->sectionRepo->getSectionInfoById($id, ['slug']);
            $result['url'] = '/' . $parent['slug'];
        } else {
            $result['message'] = 'Раздел отсутствует.';
        }

        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Устанавливает блокировку участника форума до даты, переданной в JSON.
     *
     * @param int $id идентификатор блокируемого участника
     */
    public function ban(ResponseBuilder $builder, HttpRequest $request, ForumUserRepository $userRepo, int $id): JsonResponse
    {
        $dateValue = (string) ($request->json['date'] ?? '');
        $result = [
            'success' => false,
        ];
        $error = [];
        $date = false;
        if ('' === $dateValue || ($date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $dateValue)) === false) {
            $error[] = 'Некорректная дата.';
        }
        if (!$userRepo->exists($id)) {
            $error[] = 'Пользователь отсутствует.';
        }
        if ([] === $error) {
            $userRepo->block($id, $date);
            $result['success'] = true;
        } else {
            $result['message'] = implode('<br>', $error);
        }
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }

    /**
     * Снимает блокировку участника форума.
     *
     * @param int $id идентификатор участника
     */
    public function unban(ResponseBuilder $builder, ForumUserRepository $userRepo, int $id): JsonResponse
    {
        $result = [
            'success' => false,
        ];

        if (!$userRepo->exists($id)) {
            $result['message'] = 'Пользователь отсутствует.';
        }
        if (!isset($result['message'])) {
            $userRepo->unblock($id);
            $result['success'] = true;
        }
        /** @var JsonResponse $response */
        $response = $builder->buildResponse(JsonResponse::class);
        $response->setBody($result);

        return $response;
    }
}

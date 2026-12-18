<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Auth\AuthService;
use Vasoft\Joke\Auth\Rights\RightsChecker;
use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Forum\Auth\ForumUserRepository;
use Vasoft\Joke\Forum\Legal\Actor;
use Vasoft\Joke\Forum\Legal\DocumentCatalog;
use Vasoft\Joke\Forum\Legal\PublicationKey;
use Vasoft\Joke\Forum\Repository\MessageRepository;
use Vasoft\Joke\Forum\Repository\TopicRepository;
use Vasoft\Joke\Http\Response\Html\PageBuilder;
use Vasoft\Joke\Templator\Component\BaseComponent;

class ForumTopicComponent extends BaseComponent
{
    private int $page = 1;
    private int $perPage = 10;
    /**
     * @var mixed|string
     */
    private mixed $basePath = '';
    private ?int $topicId = null;
    private int $messageCount = 0;
    private UserInterface $user;

    public function __construct(
        private readonly MessageRepository $messageRepo,
        private readonly TopicRepository $topicRepo,
        private readonly ForumUserRepository $forumUserRepo,
        private readonly RightsChecker $rightsChecker,
        private readonly DocumentCatalog $catalog,
        AuthService $authService,
    ) {
        $this->user = $authService->getUser();
    }

    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.topic';
    }

    public function setOptions(mixed $options): static
    {
        $this->topicId = isset($options['topicId']) ? (int) $options['topicId'] : null;
        $this->page = (int) ($options['page'] ?? 1);
        $this->perPage = (int) ($options['perPage'] ?? 10);
        // @todo: Если не передано - запросить из топика
        $this->messageCount = (int) ($options['messageCount'] ?? 0);
        $this->basePath = $options['basePath'] ?? '';

        return parent::setOptions($options);
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/topic/';
    }

    protected function beforeRender(PageBuilder $pageBuilder): void
    {
        if ($this->userCan('message.add')) {
            $js = $this->templateFile('user.js');
            if (file_exists($js)) {
                $pageBuilder->js->addToBody($js);
            }
        }
        if ($this->userCan('message.manage')) {
            $js = $this->templateFile('manager.js');
            if (file_exists($js)) {
                $pageBuilder->js->addToBody($js);
            }
        }
    }

    protected function getContext(): array
    {
        $offset = ($this->page - 1) * $this->perPage;
        $messages = $this->messageRepo->getMessages($this->topicId, $offset, $this->perPage, $this->user);
        $authors = [];
        foreach ($messages as $topic) {
            if (null !== $topic['user_id']) {
                $authors[$topic['user_id']] = false;
            }
        }
        $authors = $this->forumUserRepo->fillUserByIds($authors);

        $deleted = ['nickname' => '[Удаленный]', 'avatar' => ''];
        $release = [];
        if ($this->user->authorized && !$this->user->data->getBool('restricted', true)) {
            try {
                $release = $this->catalog->current();
            } catch (\Throwable) {
                // Сбой архива не должен препятствовать гостевому чтению.
            }
        }
        $items = [];
        $lastDate = null;
        foreach ($messages as $topic) {
            $lastDate = \DateTime::createFromFormat('Y-m-d H:i:s', $topic['created_at']);
            $items[] = [
                'id' => $topic['id'],
                'new' => false,
                'event_id' => $topic['current_event_id'],
                'edit_key' => $release && $this->userCan('message.manage') ? PublicationKey::generate() : '',
                'content' => nl2br(htmlspecialchars($topic['content'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
                'author' => null === $topic['user_id'] || !isset($authors[$topic['user_id']]) ? $deleted : $authors[$topic['user_id']],
                'created' => $lastDate->format('Y-m-d H:i'),
                'isUnread' => $this->user->authorized && 1 === $topic['is_unread'],
            ];
        }
        if ($this->user->authorized && !$this->user->data->getBool('restricted', true) && null !== $lastDate) {
            $this->topicRepo->markRead($this->topicId, Actor::from($this->user), $lastDate);
        }

        return [
            'release' => $release,
            'create_key' => $release ? PublicationKey::generate() : '',
            'topicPagerConfig' => [
                'count' => $this->messageCount,
                'page' => $this->page,
                'baseUrl' => $this->basePath,
            ],
            'topicId' => $this->topicId,
            'items' => $items,
            'canUserManage' => $this->userCan('user.manage'),
            'canManage' => [] !== $release && $this->userCan('message.manage'),
            'hasNewMessageButton' => [] !== $release && $this->userCan('message.add'),
        ];
    }

    private function userCan(string $right): bool
    {
        if ($this->user->data->getBool('banned', false)) {
            return false;
        }

        // @todo Роли, имя модуля в отдельный класс (enum)
        // @todo Сервис проверки прав форума
        return $this->rightsChecker->can($this->user, 'forum', $right);
    }
}

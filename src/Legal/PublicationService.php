<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Создаёт и редактирует материалы форума вместе с записями в журнале публикаций.
 *
 * @phpstan-type Material array{topic:int,operation:string,message?:int,subject?:string,content?:string,expected?:int,revision?:int,topicUrl?:string}
 * @phpstan-type Author array{key:string,rules:string,release:int|string,accepted:string,receipt:string}
 */
final readonly class PublicationService
{
    /**
     * Подключает хранилище, каталог документов и журнал решений.
     *
     * @param LegalRepository     $repo    соединение и операции с данными в транзакции
     * @param DocumentCatalog     $catalog каталог редакций документов
     * @param AgreementRepository $events  журнал решений участника
     */
    public function __construct(
        private LegalRepository $repo,
        private DocumentCatalog $catalog,
        private AgreementRepository $events,
    ) {}

    /**
     * Создаёт тему и первое сообщение в одной транзакции.
     *
     * @param Actor          $actor   участник с версией авторизации на момент входа
     * @param PublicationKey $form    ключ отправки и номер выпуска документов
     * @param int            $section идентификатор раздела форума
     * @param string         $subject заголовок темы
     * @param string         $message текст сообщения
     *
     * @return array<string,mixed> идентификаторы темы, сообщения и события, номер редакции и адрес темы
     */
    public function createTopic(Actor $actor, PublicationKey $form, int $section, string $subject, string $message): array
    {
        $subject = self::text($subject, 255);
        $content = self::text($message, 5000);

        return $this->publish($actor, $form, $section, function () use ($actor, $section, $subject, $content) {
            $id = $actor->id;
            $this->requirePermission($id, 'topic.add');
            $path = $this->repo->row(
                <<<'SQL'
                        SELECT s.slug,p.slug parent FROM forum_section s
                        JOIN forum_section p ON p.id=s.parent_id WHERE s.id=:section LOCK IN SHARE MODE
                    SQL,
                compact('section'),
            );
            $topic = $this->repo->insert(
                'INSERT INTO forum_topic(section_id,name,user_id) VALUES(:section,:subject,:id)',
                compact('section', 'subject', 'id'),
            );
            $message = $this->insertMessage($topic, $id, $content);
            $topicUrl = '/' . rawurlencode($path['parent']) . '/' . rawurlencode($path['slug']) . '/' . $topic;

            return compact('topic', 'message', 'subject', 'content', 'topicUrl') + ['operation' => 'topic_create'];
        });
    }

    /**
     * Добавляет ответ в доступную тему.
     *
     * @param Actor          $actor   участник с версией авторизации на момент входа
     * @param PublicationKey $form    ключ отправки и номер выпуска документов
     * @param int            $topic   идентификатор темы
     * @param string         $message текст сообщения
     *
     * @return array<string,mixed> идентификаторы ответа, темы и события, номер редакции
     */
    public function reply(Actor $actor, PublicationKey $form, int $topic, string $message): array
    {
        $content = self::text($message, 5000);

        return $this->publish($actor, $form, $topic, function () use ($actor, $topic, $content) {
            $this->lockTopic($topic);
            $this->requirePermission($actor->id, 'message.add');
            $message = $this->insertMessage($topic, $actor->id, $content);

            return compact('topic', 'message', 'content') + ['operation' => 'reply_create'];
        });
    }

    /**
     * Изменяет заголовок темы после сверки версии.
     *
     * @param Actor          $actor    участник с версией авторизации на момент входа
     * @param PublicationKey $form     ключ отправки и номер выпуска документов
     * @param int            $topic    идентификатор темы
     * @param int            $expected идентификатор события редакции, которую видел пользователь
     * @param string         $subject  заголовок темы
     *
     * @return array<string,mixed> идентификаторы темы и события, номер новой редакции
     */
    public function editTitle(Actor $actor, PublicationKey $form, int $topic, int $expected, string $subject): array
    {
        $subject = self::text($subject, 255);

        return $this->publish($actor, $form, $topic, function () use ($actor, $topic, $expected, $subject) {
            $target = $this->lockTopic($topic);
            $edit = $this->checkEdit($actor, 'topic', $target, $expected);
            $this->repo->db->execute('UPDATE forum_topic SET name=:subject WHERE id=:topic', compact('subject', 'topic'));

            return compact('topic', 'subject') + $edit;
        });
    }

    /**
     * Изменяет сообщение. Правка чужого текста или передача служебной заметки требует прав модератора.
     *
     * @param Actor          $actor    участник с версией авторизации на момент входа
     * @param PublicationKey $form     ключ отправки и номер выпуска документов
     * @param int            $message  идентификатор сообщения
     * @param int            $expected идентификатор события редакции, которую видел пользователь
     * @param string         $body     новый текст сообщения
     * @param ?string        $note     внутренняя заметка модератора
     *
     * @return array<string,mixed> идентификаторы сообщения, темы и события, номер новой редакции
     */
    public function editBody(Actor $actor, PublicationKey $form, int $message, int $expected, string $body, ?string $note = null): array
    {
        $content = self::text($body, 5000);
        if (null !== $note && (strlen($note) > 65535 || !mb_check_encoding($note, 'UTF-8'))) {
            throw new \DomainException('invalid_material');
        }

        return $this->publish($actor, $form, $message, function () use ($actor, $message, $expected, $content, $note) {
            $topic = (int) $this->repo->row('SELECT topic_id FROM forum_messages WHERE id=:message', compact('message'))['topic_id'];
            $this->lockTopic($topic);
            $target = $this->repo->row(
                'SELECT user_id,hidden,current_event_id FROM forum_messages WHERE id=:message AND topic_id=:topic FOR UPDATE',
                compact('message', 'topic'),
            );
            $edit = $this->checkEdit($actor, 'message', $target, $expected, $note);
            $this->repo->db->execute(
                <<<'SQL'
                        UPDATE forum_messages SET content=:content,admin_note=COALESCE(:note,admin_note),
                        updated_at=NOW() WHERE id=:message
                    SQL,
                compact('content', 'note', 'message'),
            );

            return compact('topic', 'message', 'content') + $edit;
        });
    }

    /**
     * Вычисляет SHA-256 по операции, идентификаторам и тексту. Длина каждого поля записывается перед его байтами.
     *
     * @param string $operation вид операции с материалом
     * @param int    $topic     идентификатор темы
     * @param ?int   $message   идентификатор сообщения или null для правки заголовка
     * @param string $subject   заголовок темы
     * @param string $content   текст сообщения
     *
     * @return string контрольная сумма в шестнадцатеричной записи
     */
    public static function digest(string $operation, int $topic, ?int $message, string $subject, string $content): string
    {
        $bytes = '';
        foreach (['v1', $operation, (string) $topic, (string) $message, $subject, $content] as $part) {
            $bytes .= pack('N', strlen($part)) . $part;
        }

        return hash('sha256', $bytes);
    }

    /**
     * Проверяет прямое назначение права и права через роли участника.
     *
     * @param int    $id    идентификатор пользователя
     * @param string $right код права в модуле форума
     *
     * @throws \DomainException право отсутствует
     */
    private function requirePermission(int $id, string $right): void
    {
        if (!$this->repo->db->query(
            <<<'SQL'
                    SELECT ri.id FROM right_item ri
                    WHERE ri.module='forum' AND ri.name=:right AND (
                        EXISTS(SELECT 1 FROM user_right WHERE user_id=:id AND right_id=ri.id)
                        OR EXISTS(
                            SELECT 1 FROM user_role u JOIN role_right r ON r.role_id=u.role_id
                            WHERE u.user_id=:uid AND r.right_id=ri.id
                        )
                    ) LOCK IN SHARE MODE
                SQL,
            compact('id', 'right') + ['uid' => $id],
        )->fetch()) {
            throw new \DomainException('forbidden');
        }
    }

    /**
     * Очищает заголовок или сообщение и проверяет длину текста.
     *
     * @param string $value исходный текст
     * @param int    $limit максимальное число символов
     *
     * @throws \DomainException неверная кодировка или длина
     */
    private static function text(string $value, int $limit): string
    {
        $value = trim(strip_tags($value));
        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < 10 || mb_strlen($value) > $limit) {
            throw new \DomainException('invalid_material');
        }

        return $value;
    }

    /**
     * Блокирует опубликованную тему до обращения к её сообщениям.
     *
     * @param int $topic идентификатор темы
     *
     * @return array<string,mixed> автор, видимость и текущая редакция темы
     *
     * @throws \DomainException тема недоступна
     */
    private function lockTopic(int $topic): array
    {
        $target = $this->repo->row(
            'SELECT user_id,hidden,current_event_id FROM forum_topic WHERE id=:topic FOR UPDATE',
            compact('topic'),
        );
        if ($target['hidden'] || !$target['current_event_id']) {
            throw new \DomainException('unavailable');
        }

        return $target;
    }

    /**
     * Добавляет первое сообщение темы или ответ.
     *
     * @param int    $topic   идентификатор темы
     * @param int    $id      идентификатор автора
     * @param string $content проверенный текст
     */
    private function insertMessage(int $topic, int $id, string $content): int
    {
        return $this->repo->insert(
            'INSERT INTO forum_messages(topic_id,user_id,content) VALUES(:topic,:id,:content)',
            compact('topic', 'id', 'content'),
        );
    }

    /**
     * Проверяет версию заблокированного материала и право на правку.
     *
     * @param Actor               $actor    участник, выполняющий правку
     * @param string              $scope    объект права, topic или message
     * @param array<string,mixed> $target   данные темы или сообщения
     * @param int                 $expected идентификатор события из формы
     * @param ?string             $note     служебная заметка модератора
     *
     * @return array{operation:string,expected:int,revision:int} реквизиты новой редакции
     *
     * @throws \DomainException материал скрыт, версия устарела или прав недостаточно
     */
    private function checkEdit(Actor $actor, string $scope, array $target, int $expected, ?string $note = null): array
    {
        if ($target['hidden'] || $expected <= 0 || (int) $target['current_event_id'] !== $expected) {
            throw new \DomainException('revision_conflict');
        }
        $moderation = (int) $target['user_id'] !== $actor->id || null !== $note;
        $this->requirePermission($actor->id, $scope . ($moderation ? '.manage' : '.add'));
        $revision = 1 + (int) $this->repo->row(
            'SELECT revision FROM forum_publication_event WHERE id=:expected',
            compact('expected'),
        )['revision'];
        $operation = $moderation ? 'moderation' : ('topic' === $scope ? 'title_edit' : 'body_edit');

        return compact('operation', 'expected', 'revision');
    }

    /**
     * Проверяет допуск, сохраняет материал и фиксирует событие в одной транзакции.
     *
     * @param Actor               $actor  участник с версией авторизации на момент входа
     * @param PublicationKey      $form   ключ отправки и номер выпуска документов
     * @param int                 $object идентификатор раздела, темы или сообщения из запроса
     * @param callable():Material $save   проверка прав и запись материала
     *
     * @return array<string,mixed> данные для ответа клиенту после фиксации публикации
     *
     * @throws \DomainException публикация недоступна, данные неверны или версия устарела
     */
    private function publish(Actor $actor, PublicationKey $form, int $object, callable $save): array
    {
        if ($object <= 0) {
            throw new \DomainException('invalid_material');
        }

        return $this->repo->decision($form, function () use ($actor, $form, $save) {
            $author = $this->authorize($actor, $form);
            $saved = $save();

            return $this->record($form->key, $author, $saved);
        });
    }

    /**
     * Проверяет выпуск, участника, его решения и уникальность отправки до изменения материала.
     *
     * @param Actor          $actor участник с версией авторизации на момент входа
     * @param PublicationKey $form  ключ отправки и номер выпуска документов
     *
     * @return Author ключ автора и реквизиты принятия правил
     *
     * @throws \DomainException выпуск устарел, доступ утрачен или отправка уже обработана
     */
    private function authorize(Actor $actor, PublicationKey $form): array
    {
        $release = $this->catalog->current();
        if ($form->release !== (string) $release['id']) {
            throw new \DomainException('release_changed');
        }
        $account = $this->repo->account($actor);
        $active = $this->events->active($account['subject_key']);
        if ($this->events->requiredFlags($release, $active)) {
            throw new \DomainException('renewal_required');
        }
        if (!$account['unblocked']) {
            throw new \DomainException('forbidden');
        }
        $key = $form->key;
        if ($this->repo->db->query('SELECT id FROM forum_publication_event WHERE request_key=UNHEX(:key)', compact('key'))->fetch()) {
            throw new \DomainException('already_processed');
        }

        return [
            'key' => $account['author_key'],
            'rules' => $release['rules_code'],
            'release' => $release['id'],
            'accepted' => $active['rules']['accepted_at'],
            'receipt' => $active['rules']['receipt_key'],
        ];
    }

    /**
     * Сверяет сохранённый текст, записывает событие и связывает его с изменёнными строками.
     *
     * @param string   $key    ключ отправки
     * @param Author   $author ключ автора и реквизиты принятия правил
     * @param Material $saved  сохранённый материал
     *
     * @return array<string,mixed> результат публикации с идентификатором события
     *
     * @throws \RuntimeException сохранённый текст отличается от переданного
     */
    private function record(string $key, array $author, array $saved): array
    {
        $subject = $saved['subject'] ?? '';
        $content = $saved['content'] ?? '';
        $topic = $saved['topic'];
        $message = $saved['message'] ?? null;
        $operation = $saved['operation'];
        $moderation = 'moderation' === $operation;
        $expected = $saved['expected'] ?? null;
        $revision = $saved['revision'] ?? 1;
        if (('' !== $subject && $this->repo->row('SELECT name FROM forum_topic WHERE id=:topic', compact('topic'))['name'] !== $subject)
            || ($message && $this->repo->row('SELECT content FROM forum_messages WHERE id=:message', compact('message'))['content'] !== $content)) {
            throw new \RuntimeException('storage_mismatch');
        }
        $digest = self::digest($operation, $topic, $message, $subject, $content);
        $event = $this->repo->insert(
            <<<'SQL'
                    INSERT INTO forum_publication_event
                    (request_key,operation,topic_id,message_id,revision,previous_id,digest,format,occurred_at,
                    actor_key,actor_kind,rules_code,release_id,accepted_at,acceptance_ref,auth_method)
                    VALUES(UNHEX(:key),:operation,:topic,:message,:revision,:expected,UNHEX(:digest),'v1',UTC_TIMESTAMP(6),
                    :author,:kind,:rules,:release,:accepted,:receipt,'email_link')
                SQL,
            compact('key', 'operation', 'topic', 'message', 'revision', 'expected', 'digest') + [
                'author' => $author['key'], 'kind' => $moderation ? 'moderator' : 'self',
                'rules' => $moderation ? null : $author['rules'], 'release' => $moderation ? null : $author['release'],
                'accepted' => $moderation ? null : $author['accepted'],
                'receipt' => $moderation ? null : $author['receipt'],
            ],
        );
        if ('' !== $subject) {
            $this->repo->write(
                'UPDATE forum_topic SET current_event_id=:event WHERE id=:topic',
                compact('event', 'topic'),
            );
        }
        if ($message) {
            $this->repo->write(
                'UPDATE forum_messages SET current_event_id=:event WHERE id=:message',
                compact('event', 'message'),
            );
        }
        $result = ['success' => true, 'id' => $message ?? $topic, 'topicId' => $topic, 'event_id' => $event,
            'revision' => $revision];
        if (isset($saved['topicUrl'])) {
            $result['topicUrl'] = $saved['topicUrl'];
        }

        return $result;
    }
}

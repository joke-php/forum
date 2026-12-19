<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

class ForumPublicationsComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.publications';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/publications/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function getContext(): array
    {
        $names = ['topic_create' => 'Создание темы', 'reply_create' => 'Публикация ответа', 'title_edit' => 'Изменение заголовка', 'body_edit' => 'Изменение сообщения', 'moderation' => 'Действие модератора'];
        $items = [];
        foreach ((array) ($this->options['publications'] ?? []) as $publication) {
            if (!is_array($publication)) {
                continue;
            }
            $operation = $publication['operation'] ?? null;
            $code = $publication['rules_code'] ?? null;
            $url = is_string($code) && preg_match('/^rules-[a-z0-9._-]{1,55}$/D', $code) && ($publication['url'] ?? null) === '/legal/' . $code ? '/legal/' . $code : '';
            $items[] = [
                'action' => is_string($operation) ? ($names[$operation] ?? 'Неизвестное действие') : 'Неизвестное действие',
                'date' => is_string($publication['occurred_at'] ?? null) ? $publication['occurred_at'] : '',
                'topic' => is_numeric($publication['topic_id'] ?? null) ? (string) $publication['topic_id'] : '',
                'message' => is_numeric($publication['message_id'] ?? null) ? (string) $publication['message_id'] : '',
                'revision' => is_numeric($publication['revision'] ?? null) ? (string) $publication['revision'] : '',
                'url' => $url, 'code' => $url ? $code : '',
                'digest' => is_string($publication['digest'] ?? null) ? $publication['digest'] : '',
                'format' => is_string($publication['format'] ?? null) ? $publication['format'] : '',
            ];
        }

        return ['items' => $items];
    }
}

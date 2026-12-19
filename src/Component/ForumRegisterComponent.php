<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

class ForumRegisterComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.register';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/register/';
    }

    public function setOptions(mixed $options): static
    {
        // При отсутствии опций очищаем данные предыдущей регистрации.
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function getContext(): array
    {
        $options = $this->options ?? [];
        $success = true === ($options['success'] ?? false);
        $showForm = !$success && true === ($options['showForm'] ?? false);

        return [
            'success' => $success,
            'showForm' => $showForm,
            'errors' => $options['errors'] ?? [],
            'email' => $options['email'] ?? '',
            'nickname' => $options['nickname'] ?? '',
            'agreements' => [
                'release' => $options['release'] ?? [],
                'request_key' => $options['request_key'] ?? '',
                'requiredKinds' => ['rules', 'consent'],
            ],
        ];
    }
}

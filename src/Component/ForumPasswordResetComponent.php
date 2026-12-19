<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Http\Response\Html\PageBuilder;
use Vasoft\Joke\Templator\Component\BaseComponent;

/** Выводит форму запроса или установки нового пароля. */
class ForumPasswordResetComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.password.reset';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/password/reset/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function beforeRender(PageBuilder $pageBuilder): void
    {
        $js = $this->templateFile('reset.js');
        if (is_file($js)) {
            $pageBuilder->js->addToBody($js);
        }
    }

    protected function getContext(): array
    {
        $mode = $this->options['mode'] ?? 'request';

        return [
            'isRequest' => 'request' === $mode,
            'isReset' => 'reset' === $mode,
            'success' => true === ($this->options['success'] ?? false),
            'errors' => is_array($this->options['errors'] ?? null)
                ? array_values(array_filter($this->options['errors'], 'is_string'))
                : [],
        ];
    }
}

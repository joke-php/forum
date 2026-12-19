<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Http\Response\Html\PageBuilder;
use Vasoft\Joke\Templator\Component\BaseComponent;

class ForumActivateComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.activate';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/activate/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function beforeRender(PageBuilder $pageBuilder): void
    {
        $js = $this->templateFile('activate.js');
        if (is_file($js)) {
            $pageBuilder->js->addToBody($js);
        }
    }

    protected function getContext(): array
    {
        return [
            'success' => true === ($this->options['success'] ?? false),
            'error' => true === ($this->options['error'] ?? false),
        ];
    }
}

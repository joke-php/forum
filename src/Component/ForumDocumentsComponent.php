<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

/**
 * Отображает текущие документы форума.
 */
class ForumDocumentsComponent extends BaseComponent
{
    /** @var array<string, mixed> */
    private array $release = [];
    private bool $compact = false;

    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.documents';
    }

    public function setOptions(mixed $options): static
    {
        $this->release = is_array($options['release'] ?? null) ? $options['release'] : [];
        $this->compact = ($options['compact'] ?? false) === true;

        return parent::setOptions($options);
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/documents/';
    }

    protected function getContext(): array
    {
        return ['release' => $this->release, 'compact' => $this->compact];
    }
}

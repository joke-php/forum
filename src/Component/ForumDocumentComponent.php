<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

/**
 * Показывает одну редакцию документа форума.
 */
final class ForumDocumentComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.document';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/document/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function getContext(): array
    {
        $document = $this->options['document'] ?? [];
        $error = $this->options['error'] ?? '';
        if ('' !== $error || [] === $document) {
            return ['error' => '' !== $error ? $error : 'Документ временно недоступен. Попробуйте открыть его позже.'];
        }

        $currentCode = $this->options['currentCode'] ?? '';

        return [
            'error' => '',
            'document' => $document,
            'outdated' => '' !== $currentCode && $currentCode !== $document['code'],
        ];
    }
}

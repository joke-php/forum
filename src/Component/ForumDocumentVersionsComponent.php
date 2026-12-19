<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

/**
 * Показывает редакции документа и периоды их действия в порядке каталога.
 */
class ForumDocumentVersionsComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.document.versions';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/document/versions/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function getContext(): array
    {
        $kind = $this->options['kind'] ?? '';
        $valid = in_array($kind, ['rules', 'privacy', 'consent'], true);
        $context = ['kind' => $valid ? $kind : '', 'versions' => [], 'error' => true];
        $versions = $this->options['versions'] ?? [];
        if (!$valid || '' !== ($this->options['error'] ?? '') || !is_array($versions)) {
            return $context;
        }

        foreach ($versions as $version) {
            $code = $version['code'] ?? null;
            if (($version['kind'] ?? null) !== $kind || !is_string($code)
                || !preg_match('/^' . $kind . '-[a-z0-9._-]{1,55}$/D', $code)
                || ($version['url'] ?? null) !== '/legal/' . $code) {
                return $context;
            }
        }

        return ['kind' => $kind, 'versions' => $versions, 'error' => false];
    }
}

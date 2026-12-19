<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

/** Отображает поля принятия документов одного выпуска. */
class ForumAgreementsFormComponent extends BaseComponent
{
    private array $context = ['valid' => false];

    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.agreements.form';
    }

    public function setOptions(mixed $options): static
    {
        $this->context = $this->buildContext($options);

        return parent::setOptions($options);
    }

    private function buildContext(mixed $options): array
    {
        if (!is_array($options)) {
            return ['valid' => false];
        }
        $requiredKinds = $options['requiredKinds'] ?? null;
        $release = $options['release'] ?? null;
        $key = $options['request_key'] ?? null;
        if (!$this->isValidRequiredKinds($requiredKinds)) {
            return ['valid' => false];
        }
        if (!$this->isValidRelease($release)) {
            return ['valid' => false];
        }
        if (!$this->isValidRequestKey($key)) {
            return ['valid' => false];
        }

        return [
            'release' => $release,
            'request_key' => $key,
            'rules' => in_array('rules', $requiredKinds, true),
            'consent' => in_array('consent', $requiredKinds, true),
            'valid' => true,
        ];
    }

    private function isValidRequiredKinds(mixed $kinds): bool
    {
        if (!is_array($kinds) || !array_is_list($kinds) || !$kinds) {
            return false;
        }
        $seen = [];
        foreach ($kinds as $kind) {
            if (!in_array($kind, ['rules', 'consent'], true)) {
                return false;
            }
            if (isset($seen[$kind])) {
                return false;
            }
            $seen[$kind] = true;
        }

        return true;
    }

    private function isValidRelease(mixed $release): bool
    {
        if (!is_array($release) || !$this->isValidReleaseId($release['id'] ?? null)) {
            return false;
        }

        return array_all(
            ['rules', 'consent', 'privacy'],
            fn(string $kind): bool => $this->isValidDocument($release[$kind] ?? null, $kind),
        ) && array_all(
            ['rules_label', 'consent_label'],
            fn(string $label): bool => $this->isNonEmptyText($release[$label] ?? null),
        );
    }

    private function isValidReleaseId(mixed $id): bool
    {
        if (!is_string($id) && !is_int($id)) {
            return false;
        }

        return (bool) preg_match('/^[1-9][0-9]{0,19}$/D', (string) $id);
    }

    private function isValidRequestKey(mixed $key): bool
    {
        return is_string($key) && (bool) preg_match('/^[a-f0-9]{32}$/D', $key);
    }

    private function isValidDocument(mixed $document, string $kind): bool
    {
        if (!is_array($document) || !is_string($document['code'] ?? null)) {
            return false;
        }
        $code = $document['code'];
        if (!preg_match('/^' . $kind . '-[a-z0-9._-]{1,55}$/D', $code)) {
            return false;
        }
        if (($document['kind'] ?? null) !== $kind || ($document['url'] ?? null) !== '/legal/' . $code) {
            return false;
        }

        return $this->isNonEmptyText($document['title'] ?? null);
    }

    private function isNonEmptyText(mixed $text): bool
    {
        return is_string($text) && '' !== trim($text);
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/agreements/form/';
    }

    protected function getContext(): array
    {
        return $this->context;
    }
}

<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Component;

use Vasoft\Joke\Templator\Component\BaseComponent;

class ForumAgreementsComponent extends BaseComponent
{
    public static function vendor(): string
    {
        return 'vasoft';
    }

    public static function name(): string
    {
        return 'forum.agreements';
    }

    public function getDefaultTemplatePath(): string
    {
        return dirname(__DIR__, 2) . '/templates/components/vasoft/forum/agreements/';
    }

    public function setOptions(mixed $options): static
    {
        return parent::setOptions(is_array($options) ? $options : []);
    }

    protected function getContext(): array
    {
        $names = ['rules' => 'Правила форума', 'consent' => 'Согласие на обработку персональных данных'];
        $reasons = ['withdrawal' => 'Отзыв', 'closure' => 'Закрытие аккаунта', 'superseded' => 'Замена редакции', 'expired' => 'Истечение срока'];
        $state = $this->options['state'] ?? 'unknown';
        $state = in_array($state, ['active', 'renewal_required'], true) ? $state : 'unknown';
        $required = [];
        foreach ((array) ($this->options['requiredKinds'] ?? []) as $kind) {
            if (is_string($kind) && isset($names[$kind])) {
                $required[] = ['name' => $names[$kind]];
            }
        }
        $items = [];
        foreach ((array) ($this->options['decisions'] ?? []) as $decision) {
            if (!is_array($decision)) {
                continue;
            }
            $kind = $decision['kind'] ?? '';
            $code = $decision['document_code'] ?? '';
            if (!is_string($kind) || !isset($names[$kind]) || !is_string($code)
                || !preg_match('/^' . $kind . '-[a-z0-9._-]{1,55}$/D', $code)
                || ($decision['url'] ?? null) !== '/legal/' . $code) {
                continue;
            }
            $reason = $decision['end_reason'] ?? '';
            $items[] = [
                'kind' => $names[$kind],
                'label' => is_string($decision[$kind . '_label'] ?? null) ? $decision[$kind . '_label'] : '',
                'url' => '/legal/' . $code,
                'code' => $code,
                'accepted' => is_string($decision['accepted_at'] ?? null) ? $decision['accepted_at'] : '',
                'ended' => is_string($decision['ended_at'] ?? null) ? $decision['ended_at'] : '',
                'reason' => is_string($reason) ? ($reasons[$reason] ?? 'Причина не указана') : 'Причина не указана',
            ];
        }

        return ['active' => 'active' === $state, 'renewal' => 'renewal_required' === $state, 'unknown' => 'unknown' === $state, 'required' => $required, 'items' => $items];
    }
}

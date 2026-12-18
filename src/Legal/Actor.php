<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Contract\Auth\UserInterface;

/**
 * Идентификатор участника и версия авторизации на момент входа.
 */
final readonly class Actor
{
    /**
     * Сохраняет данные для сверки с текущей версией авторизации.
     *
     * @param int $id      идентификатор пользователя
     * @param int $version версия авторизации на момент входа
     */
    private function __construct(public int $id, public int $version) {}

    /**
     * Извлекает данные участника из контекста авторизации.
     *
     * @param UserInterface $user пользователь из контекста авторизации
     *
     * @throws \DomainException пользователь не вошёл или версия авторизации отсутствует
     */
    public static function from(UserInterface $user): self
    {
        if (!$user->authorized || !$user->id || !$user->data->has('authenticated_auth_version')) {
            throw new \DomainException('unauthorized');
        }

        return new self((int) $user->id, $user->data->getInt('authenticated_auth_version', -1));
    }
}

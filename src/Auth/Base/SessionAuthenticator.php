<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth\Base;

use Vasoft\Joke\Auth\User;
use Vasoft\Joke\Collections\PropsCollection;
use Vasoft\Joke\Contract\Auth\AuthenticatorInterface;
use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Exceptions\ConversionException;
use Vasoft\Joke\Forum\Auth\ForumUserRepository;
use Vasoft\Joke\Http\HttpRequest;

/**
 * Аутентификатор на основе HTTP-сессии.
 *
 * Извлекает идентификатор и версию авторизации из сессии.
 * Версия должна совпадать с текущей версией пользователя.
 */
class SessionAuthenticator implements AuthenticatorInterface
{
    /**
     * Ключ для хранения идентификатора пользователя в сессии.
     */
    public const string VAR_USER_DATA = 'JOKE_AUTH_USER';
    public const string VAR_AUTH_VERSION = 'JOKE_AUTH_VERSION';

    /**
     * @param HttpRequest         $request        Текущий HTTP-запрос с объектом сессии
     * @param ForumUserRepository $userRepository Репозиторий для проверки версии пользователя
     *
     * @todo репозиторий в итоге должен быть из модуля авторизации
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly ForumUserRepository $userRepository,
    ) {}

    /**
     * Пытается определить пользователя по данным сессии.
     *
     * Метод обращается к сессии за значением по ключу {@see VAR_USER_DATA}.
     *
     * @return null|UserInterface Объект пользователя с черновым ID или null, если пользователь не найден/не авторизован
     */
    public function authenticate(): ?UserInterface
    {
        try {
            $id = $this->request->session->getString(static::VAR_USER_DATA, '');
            $authVersion = $this->request->session->getInt(static::VAR_AUTH_VERSION, -1);
        } catch (ConversionException $e) {
            return null;
        }

        if ('' === $id) {
            return null;
        }

        $currentVersion = $this->userRepository->getAuthVersion((int) $id);
        if (null === $currentVersion || $authVersion !== $currentVersion) {
            return null;
        }

        return new User($id, new PropsCollection(['authenticated_auth_version' => $authVersion]));
    }
}

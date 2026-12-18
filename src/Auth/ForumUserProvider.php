<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Auth;

use Vasoft\Joke\Contract\Auth\UserInterface;
use Vasoft\Joke\Contract\Auth\UserProviderInterface;

class ForumUserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly ForumUserRepository $userRepo,
    ) {}

    /**
     * @todo  В пользователя добавить признак аутентификатора, что бы не выполнять enrich
     */
    public function loadUserById(string $id): ?UserInterface
    {
        return $this->userRepo->getActive((int) $id);
    }

    public function enrich(UserInterface $user): ?UserInterface
    {
        $loadedUser = $this->userRepo->getActive((int) $user->id);
        if (null !== $loadedUser && $user->data->has('authenticated_auth_version')) {
            if ($loadedUser->data->getInt('auth_version', -1) !== $user->data->getInt('authenticated_auth_version', -2)) {
                return null;
            }
            $loadedUser->data->set(
                'authenticated_auth_version',
                $user->data->getInt('authenticated_auth_version', 0),
            );
        }

        return $loadedUser;
    }
}

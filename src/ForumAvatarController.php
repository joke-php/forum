<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum;

use Vasoft\Joke\Forum\Auth\ForumUserRepository;
use Vasoft\Joke\Http\HttpRequest;
use Vasoft\Joke\Http\Response\ResponseBuilder;
use Vasoft\JokeAvatar\AvatarGenerator;
use Vasoft\JokeAvatar\Controller\AvatarController;
use Vasoft\JokeAvatar\Http\Response\ImageResponse;

readonly class ForumAvatarController extends AvatarController
{
    public const string UNKNOWN = ';)';

    /**
     * @param AvatarGenerator $generator Сервис генерации аватаров
     * @param HttpRequest     $request   Текущий HTTP-запрос (регистрируется в контейнере перед вызовом контроллера)
     */
    public function __construct(
        AvatarGenerator $generator,
        HttpRequest $request,
        ResponseBuilder $builder,
        private ForumUserRepository $repository,
    ) {
        parent::__construct($generator, $request, $builder);
    }

    /**
     * Генерирует аватар по публичному нику или возвращает общую заглушку.
     *
     * @param string $nickname псевдоним из маршрута в кодировке URL
     */
    public function __invoke(string $nickname): ImageResponse
    {
        if (!$this->repository->canPublishNickname(rawurldecode($nickname))) {
            $nickname = self::UNKNOWN;
        }

        $response = parent::__invoke($nickname);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

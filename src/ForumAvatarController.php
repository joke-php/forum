<?php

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
     * @param HttpRequest $request Текущий HTTP-запрос (регистрируется в контейнере перед вызовом контроллера)
     */
    public function __construct(
        AvatarGenerator $generator,
        HttpRequest $request,
        ResponseBuilder $builder,
        private ForumUserRepository $repository,
    ) {
        parent::__construct($generator,$request,$builder);
    }

    /**
     * Обрабатывает запрос на генерацию аватара с проверкой ника на существование
     *
     * Параметр nickname извлекается из маршрута (через props запроса),
     * theme — из query-параметра ?theme= (опционально).
     *
     * @param string $nickname Имя пользователя (из маршрута)
     *
     * @return ImageResponse Ответ с PNG-изображением
     */
    public function __invoke(string $nickname): ImageResponse
    {
        if (!$this->repository->nicknameExists($nickname)) {
            $nickname = self::UNKNOWN;
        }

        return parent::__invoke($nickname);
    }
}
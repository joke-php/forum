<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Contract\Http\RateLimiter\ClientIdentifierInterface;
use Vasoft\Joke\Http\HttpRequest;

/**
 * Формирует идентификатор клиента для ограничения частоты запросов.
 */
final readonly class ClientIp implements ClientIdentifierInterface
{
    /**
     * Настраивает учёт заголовка User-Agent.
     *
     * @param bool $withAgent учитывать ли хеш User-Agent для корректного адреса
     */
    public function __construct(private bool $withAgent = true) {}

    /**
     * Приводит адрес к единой записи, включая IPv4 в формате IPv6.
     *
     * @param string $ip исходный адрес клиента
     *
     * @return string адрес или строка invalid при ошибке
     */
    public static function canonical(string $ip): string
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'invalid';
        }
        $bytes = inet_pton($ip);
        if (str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            $bytes = substr($bytes, 12);
        }

        return inet_ntop($bytes);
    }

    /**
     * Строит ключ по адресу клиента и при необходимости добавляет хеш User-Agent.
     *
     * @param HttpRequest $request текущий запрос
     *
     * @return string ключ для счётчика запросов
     */
    public function identify(HttpRequest $request): string
    {
        $ip = self::canonical($request->server->getClientIp());

        return 'ip:' . $ip . ($this->withAgent && 'invalid' !== $ip ? ':ua:' . hash('sha256', $request->headers->getString('User-Agent', '')) : '');
    }
}

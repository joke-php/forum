<?php

declare(strict_types=1);

use Vasoft\Joke\Config\Environment;
use Vasoft\Joke\Forum\Legal\DeliveryService;
use Vasoft\Joke\Mail\Address;
use Vasoft\Joke\Mail\NativeTransport;

if ('cli' !== PHP_SAPI) {
    http_response_code(404);

    exit(1);
}

$sent = 0;

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $container = $app->serviceContainer;
    $delivery = $container->get(DeliveryService::class);
    $env = $container->get(Environment::class);
    $from = new Address((string) $env->getOrFail('FORUM_EMAIL_FROM'));
    $transport = new NativeTransport();

    while ($sent < 50 && $delivery->sendNext($transport, $from)) {
        ++$sent;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Ошибка обработки очереди регистрации (' . $error::class . "). Отправлено писем: {$sent}.\n");

    exit(1);
}

if ($sent > 0) {
    fwrite(STDOUT, "Отправлено писем: {$sent}.\n");
}

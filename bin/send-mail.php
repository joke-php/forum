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

$processed = 0;
$errors = 0;

try {
    $bootstrap = $argv[1] ?? dirname(__DIR__) . '/bootstrap/app.php';
    $app = require $bootstrap;
    $container = $app->serviceContainer;
    $delivery = $container->get(DeliveryService::class);
    $env = $container->get(Environment::class);
    $from = new Address((string) $env->getOrFail('FORUM_EMAIL_FROM'));
    $transport = new NativeTransport();
    while ($processed < 50) {
        try {
            if (!$delivery->sendNext($transport, $from)) {
                break;
            }
        } catch (RuntimeException $error) {
            if ('delivery_failed' !== $error->getMessage()) {
                throw $error;
            }
            ++$errors;
        }
        ++$processed;
    }
} catch (Throwable) {
    fwrite(STDERR, "Ошибка обработки очереди писем.\n");
    exit(1);
}
if ($errors > 0) {
    fwrite(STDERR, "Не удалось передать писем: {$errors}. Обработано заданий: {$processed}.\n");
    exit(1);
}

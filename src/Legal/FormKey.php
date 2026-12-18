<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

use Vasoft\Joke\Http\HttpRequest;

/**
 * Связывает форму регистрации или решения в кабинете с сессией, назначением и выпуском документов.
 */
final readonly class FormKey
{
    /**
     * Хранит проверенные реквизиты формы.
     *
     * @param string $key     ключ отправки в шестнадцатеричной записи
     * @param string $purpose назначение формы с идентификатором пользователя для действий в кабинете
     * @param string $release номер выпуска или пустая строка для действия без выпуска
     */
    private function __construct(public string $key, public string $purpose, public string $release) {}

    /**
     * Выдаёт ключ на 30 минут. В сессии остаются до 128 последних ключей.
     *
     * @param HttpRequest $request текущий запрос
     * @param string      $purpose назначение формы с идентификатором пользователя для действий в кабинете
     * @param string      $release номер выпуска или пустая строка для действия без выпуска
     *
     * @return string ключ для поля request_key
     */
    public static function issue(HttpRequest $request, string $purpose, string $release = ''): string
    {
        $keys = self::keys($request);
        $key = bin2hex(random_bytes(16));
        $keys[$key] = [$purpose, $release, time() + 1800];
        $request->session->set('legal_forms', json_encode(array_slice($keys, -128, null, true), JSON_THROW_ON_ERROR));

        return $key;
    }

    /**
     * Отбирает ключи сессии, срок действия которых ещё не истёк.
     *
     * @param HttpRequest $request текущий запрос
     *
     * @return array<string,array{string,string,int}> назначение, выпуск и время истечения для каждого ключа
     */
    private static function keys(HttpRequest $request): array
    {
        return array_filter(
            json_decode($request->session->getString('legal_forms', '{}'), true, flags: JSON_THROW_ON_ERROR),
            static fn(array $item) => $item[2] >= time(),
        );
    }

    /**
     * Сверяет данные отправленной формы с записью в сессии.
     *
     * @param HttpRequest         $request текущий запрос
     * @param string              $purpose назначение формы с идентификатором пользователя для действий в кабинете
     * @param array<string,mixed> $input   поля отправленной формы
     *
     * @throws \DomainException ключ просрочен или данные формы не совпадают
     */
    public static function check(HttpRequest $request, string $purpose, array $input): self
    {
        $key = $input['request_key'] ?? null;
        $release = $input['release_id'] ?? '';
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)
            || !is_string($release) || ('' !== $release && !preg_match('/^[1-9][0-9]{0,19}$/D', $release))
            || array_slice(self::keys($request)[$key] ?? [], 0, 2) !== [$purpose, $release]) {
            throw new \DomainException('request_expired');
        }

        return new self($key, $purpose, $release);
    }

    /**
     * Проверяет, что ключ подходит для выполняемого действия и выпуска.
     *
     * @param string $purpose назначение формы с идентификатором пользователя для действий в кабинете
     * @param string $release номер выпуска или пустая строка для действия без выпуска
     *
     * @throws \DomainException назначение или выпуск изменились
     */
    public function require(string $purpose, string $release = ''): void
    {
        if ($this->purpose !== $purpose || $this->release !== $release) {
            throw new \DomainException('release_changed');
        }
    }

    /**
     * Разбирает исходное тело формы до объединения одноимённых полей средствами PHP.
     *
     * @param string       $body    исходное тело запроса в формате application/x-www-form-urlencoded
     * @param list<string> $allowed допустимые имена полей
     *
     * @return array<string,string> декодированные поля формы
     *
     * @throws \DomainException получено неизвестное или повторяющееся поле
     */
    public static function parse(string $body, array $allowed): array
    {
        $fields = [];
        foreach (explode('&', $body) as $pair) {
            [$name, $value] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
            if (!in_array($name, $allowed, true) || isset($fields[$name])) {
                throw new \DomainException('invalid_decision');
            }
            $fields[$name] = $value;
        }

        return $fields;
    }
}

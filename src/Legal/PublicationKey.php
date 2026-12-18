<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Legal;

/**
 * Идентификатор отправки материала и выпуск документов, показанный в форме публикации.
 */
final readonly class PublicationKey
{
    /**
     * Проверяет формат ключа отправки и номера выпуска.
     *
     * @param string $key     ключ отправки в шестнадцатеричной записи
     * @param string $release номер выпуска документов из формы публикации
     *
     * @throws \DomainException неверный формат реквизитов публикации
     */
    public function __construct(public string $key, public string $release)
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key) || !preg_match('/^[1-9][0-9]{0,19}$/D', $release)) {
            throw new \DomainException('invalid_material');
        }
    }

    /**
     * Создаёт ключ для новой отправки. При повторе той же отправки используют прежний ключ.
     *
     * @return string 32 шестнадцатеричных символа в нижнем регистре
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(16));
    }
}

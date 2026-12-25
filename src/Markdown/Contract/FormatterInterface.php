<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum\Markdown\Contract;

use Vasoft\Joke\Forum\Markdown\Document;

/**
 * Разбирает Markdown в документ
 */
interface FormatterInterface
{
    /**
     * Построение дерева для подготовки вывода.
     */
    public function parse(string $markdown): Document;

    /**
     * Формирует HTML из документа.
     */
    public function render(Document $document, RenderDataInterface $data): string;

    /**
     * Преобразует Markdown в HTML.
     */
    public function format(string $markdown, RenderDataInterface $data): string;
}

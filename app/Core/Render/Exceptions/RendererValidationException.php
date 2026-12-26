<?php

declare(strict_types=1);

namespace App\Core\Render\Exceptions;

/** 422: the props did not pass the template's schema. */
final class RendererValidationException extends RendererException
{
    /**
     * @param  list<array{path: string, message: string}>  $issues
     */
    public function __construct(
        string $message,
        public readonly array $issues = [],
    ) {
        parent::__construct($message);
    }
}

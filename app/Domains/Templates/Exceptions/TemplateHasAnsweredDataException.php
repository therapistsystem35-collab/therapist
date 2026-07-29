<?php

declare(strict_types=1);

namespace App\Domains\Templates\Exceptions;

use LogicException;

final class TemplateHasAnsweredDataException extends LogicException
{
    public const DEFAULT_MESSAGE = 'This template cannot be deleted because it has filled clinical answers. Deactivate it instead.';

    public static function hasAnsweredData(): self
    {
        return new self(self::DEFAULT_MESSAGE);
    }
}

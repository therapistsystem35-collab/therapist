<?php

declare(strict_types=1);

namespace App\Domains\Templates\Exceptions;

use LogicException;

final class FormEntryCannotBeUpdatedException extends LogicException
{
    public static function notOwned(): self
    {
        return new self('You cannot update a template assignment you do not own.');
    }
}

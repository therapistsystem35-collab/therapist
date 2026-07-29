<?php

declare(strict_types=1);

namespace App\Domains\Templates\Exceptions;

use LogicException;

final class TemplateCannotBeDeactivatedException extends LogicException
{
    public static function notOwned(): self
    {
        return new self('You cannot deactivate a template you do not own.');
    }

    public static function systemTemplateRequiresAdmin(): self
    {
        return new self('System templates can only be deactivated by an administrator.');
    }
}

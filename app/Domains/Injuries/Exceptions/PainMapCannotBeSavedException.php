<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Exceptions;

use LogicException;

final class PainMapCannotBeSavedException extends LogicException
{
    public static function notOwned(): self
    {
        return new self('You cannot save a pain map for a case you do not own.');
    }

    public static function closedCase(): self
    {
        return new self('Cannot modify the pain map on a closed case.');
    }

    public static function invalidPoint(string $reason): self
    {
        return new self($reason);
    }

    public static function tooManyPoints(int $max): self
    {
        return new self(sprintf('A pain map cannot have more than %d points.', $max));
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Templates\Exceptions;

use LogicException;

final class FormEntryAnswerCannotBeSavedException extends LogicException
{
    public static function entryNotFound(): self
    {
        return new self('Form entry not found.');
    }

    public static function notOwned(): self
    {
        return new self('You cannot save answers for this form entry.');
    }

    public static function alreadyAnswered(): self
    {
        return new self('This question already has an answer.');
    }

    public static function deactivatedField(): self
    {
        return new self('This question is deactivated and is not on this form.');
    }

    public static function closedCase(): self
    {
        return new self('Cannot modify physical examination on a closed case.');
    }

    public static function fieldNotOnTemplate(): self
    {
        return new self('This field does not belong to the assigned template.');
    }

    public static function invalidValue(string $message): self
    {
        return new self($message);
    }
}

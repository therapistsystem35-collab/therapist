<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

/**
 * A guardian phone that cannot be linked as typed. `confirmable` is true when the number belongs to
 * somebody with another name and the person adding the guardian can say that this is who they mean.
 */
final class GuardianPhoneRefusedException extends RuntimeException
{
    private function __construct(string $message, public readonly bool $confirmable)
    {
        parent::__construct($message);
    }

    /** No name in the message: the owner of a typed number may not be this practice's patient (spec 15.4 item 10). */
    public static function otherPerson(): self
    {
        return new self(__('booking.guardians.confirm_other'), true);
    }

    public static function notAllowed(): self
    {
        return new self(__('booking.guardians.not_allowed'), false);
    }

    public static function self(): self
    {
        return new self(__('booking.guardians.own_number'), false);
    }
}

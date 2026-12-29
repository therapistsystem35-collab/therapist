<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Exceptions;

use DomainException;

/**
 * A therapist gets one free trial (pilot) ever. Extends DomainException so the
 * plan assignment callers that already turn a DomainException into a form error
 * keep working.
 */
final class FreeTrialAlreadyUsedException extends DomainException
{
    public function __construct()
    {
        parent::__construct('This therapist has already used a free trial. Assign a paid plan or add days instead.');
    }
}

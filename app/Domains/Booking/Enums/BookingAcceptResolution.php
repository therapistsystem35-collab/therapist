<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * How the therapist resolves the patient when accepting (spec 11.1 step 4).
 */
enum BookingAcceptResolution: string
{
    /** No choice needed: a returning patient who is still reachable, or a phone with no owner. */
    case Auto = 'auto';

    /** The phone has an owner: create or restore this therapist's file for that existing user. */
    case LinkExisting = 'link_existing';

    /** The phone has an owner: create a dependent with no phone of their own, linked to the owner as guardian. */
    case CreateDependent = 'create_dependent';

    /** The phone has no owner but the therapist insists on a new file (a returning request whose file is gone). */
    case CreateNew = 'create_new';
}

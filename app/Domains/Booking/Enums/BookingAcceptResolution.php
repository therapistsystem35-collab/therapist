<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * How the therapist resolves the patient when accepting (spec 11.1 step 4). Which ones a request
 * offers is decided by BookingPatientResolver::options(), again under the lock at accept. Only Auto
 * needs no pick, and only when there is nothing to choose.
 */
enum BookingAcceptResolution: string
{
    /** No choice needed: a returning patient who is still reachable, or a phone with no owner. */
    case Auto = 'auto';

    /** Book one of this therapist's live files the phone reaches: the owner's own, or a dependent's. Creates nothing. */
    case BookFile = 'book_file';

    /** The owner has no file here: open this therapist's file for that existing account. Never restores one. */
    case LinkExisting = 'link_existing';

    /** The phone has an owner: create a dependent with no phone of their own, linked to the owner as guardian. */
    case CreateDependent = 'create_dependent';

    /** The file is soft deleted (edge 35): bring it back as it was. The plan patient limit applies. */
    case RestoreFile = 'restore_file';

    /** A brand new file: next to a removed one for the same person, or for a number that cannot be linked. */
    case CreateNew = 'create_new';
}

<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingAcceptResolution;

/**
 * What a therapist may choose when accepting one request (spec 11.1 step 4), worked out live from the
 * phone's current owner, never from what was stored at submit. The pending sheet shows it, and the accept
 * works it out again under the lock and refuses any choice that is not in `choices`.
 *
 * Names and file numbers are only ever those of this therapist's own patients (spec 15.4 item 10).
 */
final readonly class BookingAcceptOptions
{
    /** Nothing to choose: a returning file still reachable, or a new patient on a phone nobody owns. */
    public const string READY = 'ready';

    /** The phone reaches live files here (the owner's own, or dependents through a guardian link). */
    public const string FILES = 'files';

    /** The owner is a patient account with no file here, live or removed. */
    public const string ACCOUNT = 'account';

    /** The file this request points at, or the one the phone reaches, was removed (edge 35). */
    public const string REMOVED_FILE = 'removed_file';

    /** The owner is a therapist or admin account: never linked, never made a guardian. */
    public const string STAFF_ACCOUNT = 'staff_account';

    /** A returning request whose file the phone no longer reaches, on a phone nobody owns. */
    public const string NEW_FILE_ONLY = 'new_file_only';

    /** The phone on the request no longer parses (for example the country list changed). Reject only. */
    /** The patient said the appointment is for someone else, on a phone with no account yet. */
    public const string SOMEONE_ELSE = 'someone_else';

    public const string INVALID_PHONE = 'invalid_phone';

    /**
     * @param  list<BookingAcceptResolution>  $choices
     * @param  list<array{id: int, name: string, fileNo: string, own: bool}>  $files  live files the phone reaches, own first
     * @param  array{id: int, userId: int, name: string, fileNo: string}|null  $removedFile
     */
    public function __construct(
        public string $situation,
        public array $choices,
        public array $files = [],
        public ?array $removedFile = null,
        /** The owner has a live file of their own here, so they are this therapist's patient and may be named. */
        public bool $ownerIsPatientHere = false,
        /** A returning request whose chosen file cannot be booked as it is. */
        public bool $unresolvable = false,
        /** CreateNew creates a new person, so it needs a name. False when it opens a new file for an existing person. */
        public bool $createNewNeedsName = false,
        /** The phone belongs to an account right now. Never says whose. */
        public bool $phoneHasOwner = false,
    ) {}
}

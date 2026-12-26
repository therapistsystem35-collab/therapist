<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class ManageChangeResult
{
    public const string CHANGED = 'changed';

    /** The time picked is the one already booked. */
    public const string UNCHANGED = 'unchanged';

    /** The cutoff passed, the number is blocked, or the booking is not one the patient may move. */
    public const string NOT_ALLOWED = 'not_allowed';

    /** Taken or closed since the page was shown: the old time is kept. */
    public const string SLOT_TAKEN = 'slot_taken';

    /** The patient already has another appointment at that time. */
    public const string PATIENT_BUSY = 'patient_busy';

    /** Unknown or expired link. */
    public const string GONE = 'gone';

    public function __construct(public string $status) {}
}

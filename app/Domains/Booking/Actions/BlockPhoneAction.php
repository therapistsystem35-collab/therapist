<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingText;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Block a phone from online booking with this therapist (spec 14.5). The blocked person sees the same
 * generic message as a strike limited number and is never told why (spec 7.2.8). Only the HMAC of the
 * number and an optional note the therapist wrote for themselves are stored: the number cannot be read
 * back, so the note is how the therapist remembers who it is. Never affects manual booking.
 */
final class BlockPhoneAction
{
    use ResolvesBookingTherapist;

    public const int NOTE_MAX_LENGTH = 200;

    public function __construct(
        private readonly IBlocklistRepository $blocklist,
        private readonly BookingPhoneService $phones,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * From a number the therapist typed.
     *
     * @throws ValidationException
     */
    public function execute(string $rawPhone, ?string $note = null): void
    {
        try {
            $phone = $this->phones->parse($rawPhone);
        } catch (InvalidBookingPhoneException) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        }

        $this->executeForHash($phone->hash, $note);
    }

    /**
     * From a number the therapist already sees as a request or a patient.
     *
     * @throws ValidationException
     */
    public function executeForHash(string $phoneHash, ?string $note = null): void
    {
        $therapist = $this->therapist();
        $note = BookingText::line($note);

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw ValidationException::withMessages(['note' => 'Keep the note to '.self::NOTE_MAX_LENGTH.' characters.']);
        }

        DB::transaction(function () use ($therapist, $phoneHash, $note): void {
            $entry = $this->blocklist->add((int) $therapist->id, $phoneHash, $note !== '' ? $note : null, (int) $therapist->id);

            if ($entry->wasRecentlyCreated) {
                $this->audit->log(
                    action: 'booking_blocklist.added',
                    actorId: (int) $therapist->id,
                    newValues: ['has_note' => $note !== ''],
                    entityType: 'booking_blocklist',
                    entityId: (int) $entry->id,
                    actorType: AuditActorType::Therapist,
                );
            }
        });
    }
}

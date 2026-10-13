<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingMessageText;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read model of the pending sheet (spec 10): the live pending requests of one therapist, soonest
 * slot first, each with what the therapist needs to decide and the WhatsApp and Call links to reach
 * the patient. Conflicts are computed live with the availability engine and never stored (spec 10.5).
 * Several pending requests may ask for the same time (decision 1): each row says so.
 */
final class BookingRequestSheetService
{
    public const string CONFLICT_SLOT = 'slot';

    public const string CONFLICT_LOCATION = 'location';

    public function __construct(
        private readonly IAvailabilityService $availability,
        private readonly ILocationSettingsRepository $locations,
        private readonly IStrikeRepository $strikes,
        private readonly IReturningPatientMatcher $matcher,
        private readonly BookingPhoneService $phones,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    /**
     * Pending requests that can still be answered. One past `expires_at` is waiting for the expiry job
     * and is not shown, because it cannot be accepted any more.
     *
     * @return Collection<int, BookingRequest>
     */
    public function pendingRequests(int $therapistId): Collection
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->pending()
            ->where('expires_at', '>', CarbonImmutable::now()->setTimezone((string) config('app.timezone')))
            ->with(['patient.user', 'therapistLocation', 'phoneOwner', 'therapist.therapistProfile'])
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }

    public function pendingCount(int $therapistId): int
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->pending()
            ->where('expires_at', '>', CarbonImmutable::now()->setTimezone((string) config('app.timezone')))
            ->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(int $therapistId): array
    {
        $now = CarbonImmutable::now();
        $pending = $this->pendingRequests($therapistId);

        return $pending
            ->map(fn (BookingRequest $request): array => $this->row($request, $now, $this->sameTimeCount($request, $pending)))
            ->values()
            ->all();
    }

    /**
     * Other pending requests at the same location whose times overlap this one (spec 10.4).
     *
     * @param  Collection<int, BookingRequest>  $pending
     */
    private function sameTimeCount(BookingRequest $request, Collection $pending): int
    {
        [$start, $end] = $this->minutes($request);

        return $pending->filter(function (BookingRequest $other) use ($request, $start, $end): bool {
            if ($other->id === $request->id
                || $other->therapist_location_id !== $request->therapist_location_id
                || ! $other->date->isSameDay($request->date)) {
                return false;
            }

            [$otherStart, $otherEnd] = $this->minutes($other);

            return $otherStart < $end && $start < $otherEnd;
        })->count();
    }

    /**
     * @return array{0: int, 1: int} start and end, in minutes from midnight
     */
    private function minutes(BookingRequest $request): array
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr((string) $request->start_time, 0, 5)));
        $start = $hours * 60 + $minutes;

        return [$start, $start + (int) $request->duration_min];
    }

    /**
     * Why the slot cannot be accepted right now, or null (spec 10.5).
     */
    public function conflictFor(BookingRequest $request): ?string
    {
        $therapistId = (int) $request->therapist_id;
        $location = $request->therapist_location_id !== null
            ? $this->locations->findOwnedLocation($therapistId, (int) $request->therapist_location_id)
            : null;
        $offered = $location !== null && ($this->locations->settingsByLocation($therapistId)->get($location->id)?->offered ?? false);

        if (! $offered) {
            return self::CONFLICT_LOCATION;
        }

        $fits = $this->availability->isSlotAvailable(new SlotQueryData(
            $therapistId,
            (int) $request->therapist_location_id,
            $request->date->toDateString(),
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            isRecheck: true,
        ), substr((string) $request->start_time, 0, 5));

        return $fits ? null : self::CONFLICT_SLOT;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(BookingRequest $request, CarbonImmutable $now, int $sameTime): array
    {
        $conflict = $this->conflictFor($request);
        $start = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5));
        $owner = $request->phoneOwner;
        $patient = $request->patient;
        $name = $patient !== null ? trim((string) $patient->user?->fullName()) : trim((string) $request->full_name);
        $returning = $request->patient_type === BookingPatientType::Returning;

        $unresolvable = false;
        $comparable = null;
        $ownFileNames = [];
        $ownFileNumbers = [];

        try {
            $comparable = $this->phones->parse((string) $request->phone_e164)->comparable;
        } catch (InvalidBookingPhoneException) {
            $unresolvable = false;
        }

        // Privacy: the owner's name is never shown unless the owner already has a file with THIS therapist.
        // An account without a file here, or with files only at other therapists, is just "has an account".
        if ($owner !== null && $comparable !== null) {
            $ownFileNames = $this->matcher->reachableFileNames((int) $request->therapist_id, $comparable);

            // A new patient request on a phone that already has a file here: the patient was told nothing,
            // so the file number is how the therapist spots it.
            if ($request->patient_id === null) {
                $ownFileNumbers = $this->matcher->reachableFileNumbers((int) $request->therapist_id, $comparable);
            }
        }

        if ($request->patient_id !== null && $comparable !== null) {
            $unresolvable = ! $this->matcher->isCandidate((int) $request->therapist_id, $comparable, (int) $request->patient_id);
        }

        $expires = CarbonImmutable::instance($request->expires_at);
        $minutesLeft = max(0, (int) $now->diffInMinutes($expires, false));

        return [
            'id' => (int) $request->id,
            'name' => $name !== '' ? $name : 'Patient',
            'returning' => $returning,
            'typeLabel' => $returning ? 'Returning' : 'New',
            'dateLabel' => $start->format('D, M j'),
            'timeLabel' => $start->format('g:i A'),
            'duration' => (int) $request->duration_min,
            'locationName' => (string) ($request->therapistLocation?->name ?? ''),
            'locationDeleted' => $request->therapistLocation?->trashed() ?? true,
            'phone' => $this->phoneFormatter->format((string) $request->phone_e164),
            'whatsAppUrl' => BookingContactLinks::whatsApp($request->phone_e164, $this->prefill($request, $name)),
            'callUrl' => BookingContactLinks::tel($request->phone_e164),
            'sameTime' => $sameTime,
            'strikes' => $this->strikes->countFor((int) $request->therapist_id, (string) $request->phone_hash),
            'timeLeft' => $minutesLeft >= 60 ? intdiv($minutesLeft, 60).'h '.($minutesLeft % 60).'m' : $minutesLeft.'m',
            'expiresSoon' => $minutesLeft < 120,
            'conflict' => $conflict,
            'conflictText' => match ($conflict) {
                self::CONFLICT_LOCATION => 'This location is no longer offered for online booking. You can reject this request.',
                self::CONFLICT_SLOT => 'This time no longer fits your schedule. You can reject this request.',
                default => null,
            },
            'canAccept' => $conflict === null,
            // Only ever this therapist's own patients' names, for requests made before new patient requests on
            // a file phone were refused, or in code mode edge cases. Null when the owner has no file here.
            'ownerPatientName' => $ownFileNames !== [] ? implode(', ', $ownFileNames) : null,
            'ownerFileNo' => $ownFileNumbers !== [] ? implode(', ', $ownFileNumbers) : null,
            'ownerHasAccount' => $owner !== null,
            // New patient on a phone that already has an account: the therapist must choose (spec 11.1 step 4.2).
            'needsChoice' => ($owner !== null && $request->patient_id === null) || $unresolvable,
            'unresolvable' => $unresolvable,
        ];
    }

    /**
     * The WhatsApp text, in the language the patient booked in (spec 10.7, decision 16).
     */
    private function prefill(BookingRequest $request, string $name): string
    {
        $locale = BookingMessageText::normalizeLocale($request->locale);
        $start = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5))->locale($locale);
        $firstName = (string) (preg_split('/\s+/u', $name, 2, PREG_SPLIT_NO_EMPTY)[0] ?? '');

        return __('booking.prefill.request', [
            'name' => $firstName,
            'therapist' => $request->therapist !== null ? BookingTherapistName::for($request->therapist) : '',
            'day' => $start->translatedFormat('l j F'),
            'time' => $start->translatedFormat('g:i A'),
            'location' => (string) ($request->therapistLocation?->name ?? ''),
        ], $locale);
    }
}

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
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read model of the pending sheet (spec 10): the live pending requests of one therapist, soonest
 * slot first, each with what the therapist needs to decide. Conflicts are computed live with the
 * availability engine and never stored (spec 10.5, decision 10).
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
     * Pending requests that still hold a slot. One past `expires_at` is waiting for the expiry job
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
            ->with(['patient.user', 'therapistLocation', 'phoneOwner'])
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
        $offered = $this->locations->settingsByLocation($therapistId);
        $now = CarbonImmutable::now();

        return $this->pendingRequests($therapistId)
            ->map(fn (BookingRequest $request): array => $this->row($request, $offered, $now))
            ->values()
            ->all();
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
     * @param  Collection<int, \App\Domains\Booking\Models\BookingLocationSettings>  $offered
     * @return array<string, mixed>
     */
    private function row(BookingRequest $request, Collection $offered, CarbonImmutable $now): array
    {
        $conflict = $this->conflictFor($request);
        $start = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5));
        $owner = $request->phoneOwner;
        $patient = $request->patient;
        $name = $patient !== null ? trim((string) $patient->user?->fullName()) : trim((string) $request->full_name);
        $returning = $request->patient_type === BookingPatientType::Returning;

        $unresolvable = false;
        $comparable = null;

        try {
            $comparable = $this->phones->parse((string) $request->phone_e164)->comparable;
        } catch (InvalidBookingPhoneException) {
            $unresolvable = false;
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
            'ownerHint' => $owner !== null ? trim((string) $owner->fullName()) : null,
            // New patient on a phone that already has an account: the therapist must choose (spec 11.1 step 4.2).
            'needsChoice' => ($owner !== null && $request->patient_id === null) || $unresolvable,
            'unresolvable' => $unresolvable,
            'intake' => $this->intakeText($request->intake),
        ];
    }

    /**
     * The intake as the therapist reads it, one labelled line per answer. Null when there is none, or
     * after the purge removed it.
     *
     * @param  array<string, mixed>|null  $intake
     */
    private function intakeText(?array $intake): ?string
    {
        if (! is_array($intake) || $intake === []) {
            return null;
        }

        $lines = [];
        $labels = [
            'main_complaint' => 'Main complaint',
            'medical_history' => 'Medical history',
            'allergies' => 'Allergies',
            'medications' => 'Current medications',
        ];

        foreach ($labels as $key => $label) {
            if (! empty($intake[$key])) {
                $lines[] = $label.': '.$intake[$key];
            }
        }

        if (! empty($intake['pain_areas']) && is_array($intake['pain_areas'])) {
            $lines[] = 'Pain area: '.implode(', ', array_map(fn ($a): string => Str::headline((string) $a), $intake['pain_areas']));
        }

        if (isset($intake['pain_level'])) {
            $lines[] = 'Pain level: '.(int) $intake['pain_level'].' of 10';
        }

        if (! empty($intake['progression'])) {
            $lines[] = 'Since the last visit: '.match ((string) $intake['progression']) {
                'better' => 'better',
                'worse' => 'worse',
                default => 'about the same',
            };
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}

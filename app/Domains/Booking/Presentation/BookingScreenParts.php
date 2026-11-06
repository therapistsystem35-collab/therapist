<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;

/**
 * The pieces the booking screens are built from, as the plain JSON the React pages read
 * (resources/js/spa/lib/booking/types.ts): the therapist card, a place, a day heading, a slot,
 * the step counter, and the keys every screen ends with.
 */
final class BookingScreenParts
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
    ) {}

    /**
     * @return array{id: int, name: string, initials: string}
     */
    public static function therapist(User $therapist, ?string $name = null): array
    {
        return [
            'id' => (int) $therapist->id,
            'name' => $name !== null && $name !== '' ? $name : $therapist->fullName(),
            'initials' => $therapist->initials(),
        ];
    }

    /**
     * The therapist card at the top of a screen, under the name the patient reads.
     *
     * @return array{id: int, name: string, initials: string}
     */
    public static function displayTherapist(User $therapist): array
    {
        return self::therapist($therapist, BookingTherapistName::for($therapist));
    }

    /**
     * @return array{id: int, name: string, address: string}|null
     */
    public static function place(?TherapistLocation $location): ?array
    {
        return $location !== null
            ? ['id' => (int) $location->id, 'name' => (string) $location->name, 'address' => (string) $location->address]
            : null;
    }

    /**
     * @return array{date: string, day: string, day_with_year: string}|null
     */
    public static function day(?CarbonInterface $date): ?array
    {
        return $date !== null
            ? ['date' => $date->toDateString(), 'day' => BookingPatientDate::day($date), 'day_with_year' => BookingPatientDate::dayWithYear($date)]
            : null;
    }

    /**
     * @return array{date: string, start_time: string, end_time: string, duration_min: int, part_of_day: string, zone_label: string, label: string}
     */
    public static function slot(SlotData $slot): array
    {
        return $slot->toArray() + ['label' => BookingPatientDate::time($slot->startTime)];
    }

    /**
     * "Step 2 of 4" and the Back link for a step (spec 7.1). The count starts after the landing page.
     * The location step counts only when more than one location is offered, the code step only when
     * a new patient is asked for one.
     *
     * @return array{step: int, total: int, back: string}
     */
    public function progress(BookingFlowContext $flow, string $step): array
    {
        $multiple = $this->pages->offeredCount($flow->therapistId) > 1;
        $code = (bool) config('booking.otp_enabled') && $flow->state->patientType() === BookingPatientType::New;

        $steps = [...($multiple ? ['location'] : []), 'time', 'details', ...($code ? ['code'] : []), 'review'];

        $back = match ($step) {
            'location' => 'landing',
            'time' => $multiple ? 'location' : 'landing',
            'details' => 'time',
            'code' => 'details',
            default => $code ? 'code' : 'details',
        };

        return [
            'step' => (int) array_search($step, $steps, true) + 1,
            'total' => count($steps),
            'back' => route('booking.public.'.$back, ['slug' => $flow->slug], false),
        ];
    }

    /**
     * The keys every screen ends with: the therapist's display name, the header, and the clinic's call
     * and WhatsApp links when there is a clinic phone.
     *
     * @param  array<string, mixed>  $header  from BookingHeaderData
     * @return array<string, mixed>
     */
    public static function closing(?User $therapist, array $header, ?string $clinicPhone = null): array
    {
        return [
            ...($therapist !== null ? ['therapistName' => BookingTherapistName::for($therapist)] : []),
            'header' => $header,
            ...($clinicPhone !== null && $clinicPhone !== '' ? ['clinicLinks' => [
                'call' => BookingContactLinks::tel($clinicPhone),
                'whatsApp' => BookingContactLinks::whatsApp($clinicPhone),
            ]] : []),
        ];
    }
}

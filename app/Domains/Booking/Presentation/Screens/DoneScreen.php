<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingShareLink;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingZoneLabel;
use Carbon\CarbonImmutable;

/**
 * Request sent or booking confirmed, with the private manage link. Built from the result kept in the
 * session (BookingDoneScreenService), so a refresh or a replay shows the same screen.
 */
final class DoneScreen
{
    public function __construct(private readonly BookingHeaderData $headers) {}

    /**
     * @param  array<string, mixed>  $result  BookingFlowState::result()
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, array $result): array
    {
        $token = (string) ($result['token'] ?? '');
        $time = (string) $result['time'];
        $locationName = (string) ($result['location_name'] ?? '');
        $clinicPhone = (string) ($result['clinic_phone'] ?? '');

        return [
            'slug' => $flow->slug,
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            // The summary below names the location: the header keeps to the therapist.
            'headerMode' => 'none',
            'result' => $result,
            'summary' => [
                'therapist' => BookingTherapistName::for($flow->therapist),
                'date' => BookingScreenParts::day(CarbonImmutable::parse((string) $result['date'])),
                'time' => $time,
                'duration' => (int) ($result['duration'] ?? 0),
                // In the page language now, not the language of the submit (the patient may have switched).
                'zone' => BookingZoneLabel::for($flow->zone),
                'location' => $locationName !== '' ? [
                    'id' => isset($result['location_id']) ? (int) $result['location_id'] : null,
                    'name' => $locationName,
                    'address' => (string) ($result['location_address'] ?? ''),
                ] : null,
                'directions' => $result['directions_url'] ?? null,
                ...($time !== '' ? ['timeLabel' => BookingPatientDate::time($time)] : []),
            ],
            'manageUrl' => $token !== '' ? route('booking.manage.show', ['token' => $token]) : null,
            'calendarUrls' => $token !== '' && ($result['status'] ?? '') === 'confirmed' ? [
                'google' => route('booking.manage.calendar', ['token' => $token]),
            ] : null,
            'clinicPhone' => $clinicPhone,
            // Only a returning patient is confirmed at once: the popup that replaces the WhatsApp.
            'saveUrl' => $token !== '' && ($result['status'] ?? '') === 'confirmed' ? BookingShareLink::save(
                CarbonImmutable::parse((string) $result['date']), $time, $locationName, route('booking.manage.show', ['token' => $token]),
            ) : null,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->none($flow->therapist), $clinicPhone),
        ];
    }
}

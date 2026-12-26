<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Http\Resources\Patient\PortalKey;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/** One online booking of the viewer or a dependant, on "My bookings". */
final class BookingRowData extends Data
{
    public function __construct(
        public ?string $personKey,
        public ?string $patientName,
        public string $therapistName,
        public ?string $location,
        public string $zone,
        public ?string $zoneLabel,
        public int $cutoffHours,
        public int $duration,
        /** Unix seconds of the start, null while the page must not show the time. */
        public ?int $start,
        public string $requestId,
        public ?string $when,
        /** Set when the booking is for someone other than the viewer. */
        public ?string $forName,
        public string $meta,
        public string $state,
        public string $statusText,
        public bool $insideCutoff,
        public bool $canCancelRequest,
        public bool $canCancelAppointment,
        /** "Change time" is offered (manage link rules: before the cutoff, returning, within the change limit). */
        public bool $canChange,
        /** It would be offered, but the change limit is used up. */
        public bool $changeLimitReached,
        /** Set only when `canChange`. */
        public ?BookingChangeTargetData $change,
    ) {}

    /**
     * @param  array{request: BookingRequest, view: ManageLinkView, userId: ?int, patientName: ?string, readOnly: bool, canChange?: bool, changeLimitReached?: bool}  $row
     */
    public static function forRow(array $row, string $ownName, Request $request): self
    {
        $view = $row['view'];
        $name = $view->therapist?->fullName() ?? '';
        $patientName = $row['patientName'];
        $canChange = (bool) ($row['canChange'] ?? false);

        return new self(
            personKey: $row['userId'] ? PortalKey::make($request, 'person', (int) $row['userId']) : null,
            patientName: $patientName,
            therapistName: $name,
            location: $view->location?->name,
            zone: $view->zone,
            zoneLabel: $view->zone ? BookingZoneLabel::for($view->zone) : null,
            cutoffHours: $view->cutoffHours,
            duration: $view->durationMin,
            start: $view->date && $view->time
                ? $view->date->setTimeFromTimeString($view->time)->shiftTimezone($view->zone)->getTimestamp()
                : null,
            requestId: EncryptedId::encode((int) $row['request']->id),
            when: $view->date !== null && $view->time !== null
                ? BookingPatientDate::shortDay($view->date).' '.$view->date->format('Y').', '.BookingPatientDate::time($view->time)
                : null,
            forName: filled($patientName) && trim((string) $patientName) !== $ownName ? (string) $patientName : null,
            meta: ($view->date !== null ? '· ' : '').$name.($view->location !== null ? ' · '.$view->location->name : ''),
            state: $view->state,
            statusText: BookingPortalCopy::statusText($view->state),
            insideCutoff: $view->insideCutoff,
            canCancelRequest: $view->canCancelRequest && ! $row['readOnly'],
            canCancelAppointment: $view->canCancelAppointment && ! $row['readOnly'],
            canChange: $canChange,
            changeLimitReached: (bool) ($row['changeLimitReached'] ?? false),
            change: $canChange && $view->appointment !== null ? new BookingChangeTargetData(
                therapistId: EncryptedId::encode((int) $row['request']->therapist_id),
                locationId: EncryptedId::encode((int) $view->appointment->therapist_location_id),
                date: CarbonImmutable::parse($view->appointment->date)->toDateString(),
                time: substr((string) $view->appointment->time, 0, 5),
            ) : null,
        );
    }
}

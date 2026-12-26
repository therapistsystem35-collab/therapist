<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use App\Http\Resources\Patient\PortalKey;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/** GET /api/patient/booking/options: who the viewer can book with, for whom and where, and the page copy. */
final class BookingOptionsData extends Data
{
    /**
     * @param  list<BookingTherapistOptionData>  $therapists
     */
    public function __construct(
        public array $therapists,
        public BookingPortalCopyData $copy,
    ) {}

    /**
     * @param  list<array{therapist: User, cutoffHours: int, patients: list<array{id: int, userId: int, name: string, fileNo: string}>, locations: list<TherapistLocation>}>  $options
     */
    public static function forViewer(array $options, bool $paused, Request $request): self
    {
        return new self(
            therapists: array_map(static fn (array $option): BookingTherapistOptionData => new BookingTherapistOptionData(
                cutoffHours: $option['cutoffHours'],
                key: PortalKey::make($request, 'therapist', (int) $option['therapist']->id),
                id: EncryptedId::encode((int) $option['therapist']->id),
                name: $option['therapist']->fullName(),
                patients: array_map(static fn (array $patient): BookingPatientChoiceData => new BookingPatientChoiceData(
                    personKey: PortalKey::make($request, 'person', $patient['userId']),
                    key: PortalKey::make($request, 'file', (int) $patient['id']),
                    id: EncryptedId::encode((int) $patient['id']),
                    name: $patient['name'],
                    fileNo: $patient['fileNo'],
                    label: $patient['fileNo'] !== ''
                        ? (string) __('booking_portal.patient_with_file', ['name' => $patient['name'], 'file' => $patient['fileNo']])
                        : $patient['name'],
                ), $option['patients']),
                locations: array_map(static fn (TherapistLocation $location): BookingLocationOptionData => new BookingLocationOptionData(
                    key: PortalKey::make($request, 'location', (int) $location->id),
                    id: EncryptedId::encode((int) $location->id),
                    name: (string) $location->name,
                ), $option['locations']),
            ), $options),
            copy: BookingPortalCopyData::forPortal($paused),
        );
    }
}

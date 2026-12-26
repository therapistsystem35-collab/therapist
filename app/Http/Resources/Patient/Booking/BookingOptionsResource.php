<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Booking;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use App\Http\Resources\Patient\PortalKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The patient "Book appointment" page: the viewer's bookable therapists, with the patients they may book
 * for and the offered locations, plus the page copy (booking_portal lang).
 *
 * @property list<array{therapist: User, cutoffHours: int, patients: list<array{id: int, userId: int, name: string, fileNo: string}>, locations: list<TherapistLocation>}> $resource
 */
final class BookingOptionsResource extends JsonResource
{
    /**
     * @param  list<array{therapist: User, cutoffHours: int, patients: list<array{id: int, userId: int, name: string, fileNo: string}>, locations: list<TherapistLocation>}>  $options
     */
    public function __construct(array $options, private readonly bool $paused = false)
    {
        parent::__construct($options);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'therapists' => array_map(static fn (array $option): array => [
                'cutoffHours' => $option['cutoffHours'],
                'key' => PortalKey::make($request, 'therapist', (int) $option['therapist']->id),
                'id' => EncryptedId::encode((int) $option['therapist']->id),
                'name' => $option['therapist']->fullName(),
                'patients' => array_map(static fn (array $patient): array => [
                    'personKey' => PortalKey::make($request, 'person', $patient['userId']),
                    'key' => PortalKey::make($request, 'file', (int) $patient['id']),
                    'id' => EncryptedId::encode((int) $patient['id']),
                    'name' => $patient['name'],
                    'fileNo' => $patient['fileNo'],
                    'label' => $patient['fileNo'] !== ''
                        ? __('booking_portal.patient_with_file', ['name' => $patient['name'], 'file' => $patient['fileNo']])
                        : $patient['name'],
                ], $option['patients']),
                'locations' => array_map(static fn (TherapistLocation $location): array => [
                    'key' => PortalKey::make($request, 'location', (int) $location->id),
                    'id' => EncryptedId::encode((int) $location->id),
                    'name' => (string) $location->name,
                ], $option['locations']),
            ], $this->resource),
            'copy' => BookingPortalCopy::labels($this->paused),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Calendar patient filter: the therapist's patient files, then walk-in names booked before.
 */
final class CalendarPatientSearchResource extends JsonResource
{
    /**
     * @param  Collection<int, mixed>  $patients  with `user` loaded
     * @param  list<string>  $guestNames
     */
    public function __construct(Collection $patients, private readonly array $guestNames)
    {
        parent::__construct($patients);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, mixed> $patients */
        $patients = $this->resource;

        $files = $patients->map(fn (mixed $patient): array => [
            'key' => 'patient-'.EncryptedId::encode((int) $patient->id),
            'kind' => 'patient',
            'id' => EncryptedId::encode((int) $patient->id),
            'name' => trim(implode(' ', array_filter([
                $patient->user?->first_name,
                $patient->user?->middle_name,
                $patient->user?->last_name,
            ], static fn (mixed $part): bool => filled($part)))),
            'phone' => $patient->user?->phone,
        ])->values()->all();

        $guests = array_map(static fn (string $name): array => [
            'key' => 'guest-'.$name,
            'kind' => 'guest',
            'id' => '',
            'name' => $name,
            'phone' => null,
        ], $this->guestNames);

        return ['results' => [...$files, ...$guests]];
    }
}

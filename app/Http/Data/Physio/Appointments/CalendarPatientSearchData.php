<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Support\EncryptedId;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** GET /api/physio/calendar/patients: the therapist's patient files, then guest names, matching the search. */
final class CalendarPatientSearchData extends Data
{
    /**
     * @param  list<CalendarSearchHitData>  $results
     */
    public function __construct(
        public array $results,
    ) {}

    /**
     * @param  Collection<int, mixed>  $patients  with `user` loaded
     * @param  list<string>  $guestNames
     */
    public static function forMatches(Collection $patients, array $guestNames): self
    {
        $files = $patients->map(static fn (mixed $patient): CalendarSearchHitData => new CalendarSearchHitData(
            key: 'patient-'.EncryptedId::encode((int) $patient->id),
            kind: CalendarSearchKind::Patient,
            id: EncryptedId::encode((int) $patient->id),
            name: trim(implode(' ', array_filter([
                $patient->user?->first_name,
                $patient->user?->middle_name,
                $patient->user?->last_name,
            ], static fn (mixed $part): bool => filled($part)))),
            phone: $patient->user?->phone,
        ))->values()->all();

        $guests = array_map(static fn (string $name): CalendarSearchHitData => new CalendarSearchHitData(
            key: 'guest-'.$name,
            kind: CalendarSearchKind::Guest,
            id: '',
            name: $name,
            phone: null,
        ), $guestNames);

        return new self([...$files, ...$guests]);
    }
}

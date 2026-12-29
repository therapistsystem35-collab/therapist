<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use App\Domains\Patients\Models\Patient;
use App\Http\Data\Shared\PhoneCountryData;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET /api/physio/patients: one cursor page of the list. The controller adds `meta` (CursorPageMeta) and
 * `total` beside `data`.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioPatientListData extends Data
{
    /**
     * @param  list<PhysioPatientRowData>  $rows
     * @param  list<PhoneCountryData>  $phoneCountries
     */
    public function __construct(
        public array $rows,
        public PatientListStatsData $stats,
        /** Pinned rows sort first (no filter applied); only then can they be dragged. */
        public bool $pinSort,
        public array $phoneCountries,
    ) {}

    /**
     * @param  CursorPaginator<int, Patient>  $page
     * @param  array{caseload: int, open_cases: int, closed_cases: int, pinned_count: int, pin_limit: int}  $stats
     */
    public static function forPage(CursorPaginator $page, array $stats, bool $pinSort): self
    {
        $rows = array_values($page->items());

        return new self(
            rows: array_map(PhysioPatientRowData::forPatient(...), $rows),
            stats: PatientListStatsData::from($stats),
            pinSort: $pinSort,
            phoneCountries: PhoneCountryData::options(),
        );
    }
}

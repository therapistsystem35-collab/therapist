<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Patients;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneCountryHelper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\CursorPaginator;

/**
 * The physio patients page: one cursor page of rows, the caseload line, whether pinned rows sort
 * first (no filter applied) and the phone countries of the add-patient modal. `meta` is the cursor.
 */
final class PhysioPatientListResource extends JsonResource
{
    /**
     * @param  CursorPaginator<int, Patient>  $page
     * @param  array{caseload: int, open_cases: int, closed_cases: int, pinned_count: int, pin_limit: int}  $stats
     */
    public function __construct(
        private readonly CursorPaginator $page,
        private readonly array $stats,
        private readonly bool $pinSort,
    ) {
        parent::__construct($page);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rows = array_values(array_filter($this->page->items(), static fn (mixed $row): bool => $row instanceof Patient));

        return [
            'rows' => PhysioPatientRowResource::collection($rows)->resolve($request),
            'stats' => $this->stats,
            'pin_sort' => $this->pinSort,
            'phone_countries' => PhoneCountryHelper::options(),
        ];
    }

    /**
     * @return array{per_page: int, total: int, next_cursor: string|null, prev_cursor: string|null, has_more: bool, has_prev: bool}
     */
    public static function meta(CursorPaginator $page, int $total): array
    {
        return [
            'per_page' => $page->perPage(),
            'total' => $total,
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
            'has_more' => $page->hasMorePages(),
            'has_prev' => $page->previousCursor() !== null,
        ];
    }
}

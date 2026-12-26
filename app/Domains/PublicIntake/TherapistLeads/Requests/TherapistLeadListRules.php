<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Requests;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSortColumn;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use Illuminate\Validation\Rule;

/**
 * The admin leads list query. `status`, `source`, `type` and `contact` also accept `all`.
 */
final class TherapistLeadListRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'status' => ['sometimes', 'nullable', Rule::in(['all', ...TherapistLeadStatus::values()])],
            'source' => ['sometimes', 'nullable', Rule::in(['all', ...TherapistLeadSource::values()])],
            'type' => ['sometimes', 'nullable', Rule::in(['all', ...TherapistLeadType::values()])],
            'region' => ['sometimes', 'nullable', 'string', 'max:120'],
            'batch' => ['sometimes', 'nullable', 'string', 'max:64'],
            'contact' => ['sometimes', 'nullable', Rule::in(['all', ...array_keys(TherapistLeadContactMethod::options())])],
            'overdue' => ['sometimes', 'boolean'],
            'new_this_week' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'nullable', Rule::in(TherapistLeadSortColumn::values())],
            'direction' => ['sometimes', 'nullable', Rule::in([TherapistLeadFilterData::DIRECTION_ASC, TherapistLeadFilterData::DIRECTION_DESC])],
            'per_page' => ['sometimes', 'nullable', 'integer', Rule::in(TherapistLeadFilterData::perPageOptions())],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * The validated query as the keys TherapistLeadFilterData::fromArray reads.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function filterInput(array $validated): array
    {
        return [
            ...$validated,
            'overdue_only' => $validated['overdue'] ?? false,
            'import_batch' => $validated['batch'] ?? null,
            'contact_method' => $validated['contact'] ?? null,
        ];
    }
}

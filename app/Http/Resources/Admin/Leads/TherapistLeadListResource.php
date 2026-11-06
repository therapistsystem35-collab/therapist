<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin leads page: one page of rows, the form options and the applied filters.
 */
final class TherapistLeadListResource extends JsonResource
{
    /**
     * @param  Collection<int, TherapistLead>  $rows
     */
    public function __construct(
        private readonly Collection $rows,
        private readonly TherapistLeadFilterData $filters,
    ) {
        parent::__construct($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $filters = $this->filters;

        return [
            'rows' => TherapistLeadRowResource::collection($this->rows)->resolve($request),
            'status_options' => self::options(TherapistLeadStatus::options()),
            'source_options' => self::options(TherapistLeadSource::options()),
            'phone_countries' => PhoneCountryHelper::options(),
            'filters' => [
                'search' => $filters->search ?? '',
                'status' => $filters->status?->value ?? 'all',
                'source' => $filters->source?->value ?? 'all',
                'overdue_only' => $filters->overdueOnly,
                'has_active_filters' => $filters->search !== null
                    || $filters->status !== null
                    || $filters->source !== null
                    || $filters->overdueOnly,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $options): array
    {
        $rows = [];

        foreach ($options as $value => $label) {
            $rows[] = ['value' => (string) $value, 'label' => $label];
        }

        return $rows;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadStatsData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin leads page: one page of rows, the stats strip (over all leads, never filtered), the form and
 * filter options and the applied filters.
 */
final class TherapistLeadListResource extends JsonResource
{
    /**
     * @param  Collection<int, TherapistLead>  $rows
     * @param  list<string>  $regions
     * @param  list<string>  $batches
     */
    public function __construct(
        private readonly Collection $rows,
        private readonly TherapistLeadFilterData $filters,
        private readonly TherapistLeadStatsData $stats,
        private readonly array $regions,
        private readonly array $batches,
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
            'stats' => [
                'total' => $this->stats->total,
                'new_this_week' => $this->stats->newThisWeek,
                'contacted' => $this->stats->contacted,
                'interested' => $this->stats->interested,
                'subscribed' => $this->stats->subscribed,
                'overdue' => $this->stats->overdue,
            ],
            'status_options' => self::options(TherapistLeadStatus::options()),
            'source_options' => self::options(TherapistLeadSource::options()),
            'type_options' => self::options(TherapistLeadType::options()),
            'contact_options' => self::options(TherapistLeadContactMethod::options()),
            'region_options' => array_map(static fn (string $region): array => ['value' => $region, 'label' => $region], $this->regions),
            'batch_options' => array_map(static fn (string $batch): array => ['value' => $batch, 'label' => $batch], $this->batches),
            'per_page_options' => TherapistLeadFilterData::perPageOptions(),
            'new_this_week_days' => max(1, (int) config('therapist_leads.new_this_week_days', 7)),
            'import' => [
                'sheet' => (string) config('therapist_leads.import.sheet', 'New leads'),
                'max_file_kb' => max(1, (int) config('therapist_leads.import.max_file_kb', 5120)),
            ],
            'phone_countries' => PhoneCountryHelper::options(),
            'filters' => [
                'search' => $filters->search ?? '',
                'status' => $filters->status?->value ?? 'all',
                'source' => $filters->source?->value ?? 'all',
                'type' => $filters->type?->value ?? 'all',
                'region' => $filters->region ?? 'all',
                'batch' => $filters->importBatch ?? 'all',
                'contact' => $filters->contactMethod?->value ?? 'all',
                'overdue_only' => $filters->overdueOnly,
                'new_this_week' => $filters->newThisWeek,
                'sort' => $filters->sort?->value ?? '',
                'direction' => $filters->direction,
                'per_page' => $filters->perPage,
                'has_active_filters' => $filters->search !== null
                    || $filters->status !== null
                    || $filters->source !== null
                    || $filters->type !== null
                    || $filters->region !== null
                    || $filters->importBatch !== null
                    || $filters->contactMethod !== null
                    || $filters->overdueOnly
                    || $filters->newThisWeek,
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

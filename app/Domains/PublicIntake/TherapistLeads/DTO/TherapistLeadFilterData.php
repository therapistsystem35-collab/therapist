<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSortColumn;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;

final readonly class TherapistLeadFilterData
{
    public const string DIRECTION_ASC = 'asc';

    public const string DIRECTION_DESC = 'desc';

    /**
     * sort null keeps the default order. direction is 'asc' or 'desc'.
     */
    public function __construct(
        public ?string $search = null,
        public ?TherapistLeadStatus $status = null,
        public ?TherapistLeadSource $source = null,
        public bool $overdueOnly = false,
        public ?TherapistLeadType $type = null,
        public ?string $region = null,
        public ?string $importBatch = null,
        public ?TherapistLeadContactMethod $contactMethod = null,
        public ?TherapistLeadSortColumn $sort = null,
        public string $direction = self::DIRECTION_ASC,
        public int $perPage = 25,
        public bool $newThisWeek = false,
    ) {}

    /**
     * Builds the filter from untrusted page state. Unknown values become "no filter", an unknown
     * sort keeps the default order, and perPage falls back to therapist_leads.default_per_page
     * unless it is one of therapist_leads.per_page_options.
     * Keys: search, status, source, overdue_only, new_this_week, type, region, import_batch,
     * contact_method, sort, direction, per_page. 'all' and '' mean no filter. new_this_week keeps
     * leads created within therapist_leads.new_this_week_days, the same window as the stat card.
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $direction = strtolower((string) self::text($input, 'direction'));
        $search = is_scalar($input['search'] ?? null) ? trim((string) $input['search']) : '';

        return new self(
            search: $search === '' ? null : $search,
            status: TherapistLeadStatus::tryFrom((string) self::text($input, 'status')),
            source: TherapistLeadSource::tryFrom((string) self::text($input, 'source')),
            overdueOnly: filter_var($input['overdue_only'] ?? false, FILTER_VALIDATE_BOOLEAN),
            type: TherapistLeadType::tryFrom((string) self::text($input, 'type')),
            region: self::text($input, 'region'),
            importBatch: self::text($input, 'import_batch'),
            contactMethod: TherapistLeadContactMethod::tryFrom((string) self::text($input, 'contact_method')),
            sort: TherapistLeadSortColumn::tryFrom((string) self::text($input, 'sort')),
            direction: $direction === self::DIRECTION_DESC ? self::DIRECTION_DESC : self::DIRECTION_ASC,
            perPage: self::normalizePerPage($input['per_page'] ?? null),
            newThisWeek: filter_var($input['new_this_week'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * @return list<int>
     */
    public static function perPageOptions(): array
    {
        $options = array_values(array_filter(
            array_map('intval', (array) config('therapist_leads.per_page_options', [25, 50, 100])),
            static fn (int $value): bool => $value > 0,
        ));

        return $options === [] ? [25] : $options;
    }

    public static function normalizePerPage(mixed $value): int
    {
        $options = self::perPageOptions();
        $candidate = is_numeric($value) ? (int) $value : 0;

        if (in_array($candidate, $options, true)) {
            return $candidate;
        }

        $default = (int) config('therapist_leads.default_per_page', 25);

        return in_array($default, $options, true) ? $default : $options[0];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function text(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' || $trimmed === 'all' ? null : $trimmed;
    }
}

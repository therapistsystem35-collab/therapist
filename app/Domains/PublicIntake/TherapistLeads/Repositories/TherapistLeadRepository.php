<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Repositories;

use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadContactData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadStatsData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSortColumn;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TherapistLeadRepository implements ITherapistLeadRepository
{
    /** Statuses still being worked; only these can be overdue. */
    private const array OPEN_STATUSES = [
        TherapistLeadStatus::NotContacted,
        TherapistLeadStatus::Contacted,
        TherapistLeadStatus::Interested,
        TherapistLeadStatus::FollowUpLater,
    ];

    public function paginate(
        TherapistLeadFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        $query = $this->filteredQuery($filters);
        $this->applySort($query, $filters);

        return $query->paginate(
            perPage: max(1, $perPage),
            pageName: self::PAGE_NAME,
            page: max(1, $page),
        );
    }

    public function find(int $id): ?TherapistLead
    {
        return TherapistLead::query()->find($id);
    }

    public function findMany(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $query = TherapistLead::query()->whereKey($ids);
        $this->applyDefaultOrder($query);

        return $query->get()->toBase();
    }

    public function existingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return TherapistLead::query()
            ->whereKey($ids)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function existsByPhoneDigits(string $phoneDigits, ?int $excludeLeadId = null): bool
    {
        if ($phoneDigits === '') {
            return false;
        }

        return $this->excluding(TherapistLead::query()->where('phone_digits', $phoneDigits), $excludeLeadId)->exists();
    }

    public function existsByInstagramHandle(string $instagramHandle, ?int $excludeLeadId = null): bool
    {
        if ($instagramHandle === '') {
            return false;
        }

        return $this->excluding(TherapistLead::query()->where('instagram_handle', $instagramHandle), $excludeLeadId)->exists();
    }

    public function existsByEmail(string $email, ?int $excludeLeadId = null): bool
    {
        if ($email === '') {
            return false;
        }

        return $this->excluding(TherapistLead::query()->where('email', $email), $excludeLeadId)->exists();
    }

    public function create(
        CreateTherapistLeadData $data,
        TherapistLeadContactData $contact,
        ?DateTimeInterface $lastContactedAt,
    ): TherapistLead {
        return TherapistLead::query()->create([
            'name' => $data->name,
            'phone' => $contact->phone,
            'phone_digits' => $contact->phoneDigits,
            'instagram_handle' => $contact->instagramHandle,
            'email' => $contact->email,
            'website' => $contact->website,
            'status' => $data->status->value,
            'notes' => $data->notes,
            'follow_up_date' => $data->followUpDate,
            'last_contacted_at' => $lastContactedAt,
            'source' => $data->source?->value,
            'type' => $data->type?->value,
            'city' => $data->city,
            'region' => $data->region,
            'followers' => $data->followers,
            'found_at' => $data->foundAt,
        ]);
    }

    public function update(
        TherapistLead $lead,
        UpdateTherapistLeadData $data,
        TherapistLeadContactData $contact,
        ?DateTimeInterface $lastContactedAt,
    ): TherapistLead {
        $lead->fill([
            'name' => $data->name,
            'phone' => $contact->phone,
            'phone_digits' => $contact->phoneDigits,
            'instagram_handle' => $contact->instagramHandle,
            'email' => $contact->email,
            'website' => $contact->website,
            'status' => $data->status->value,
            'notes' => $data->notes,
            'follow_up_date' => $data->followUpDate,
            'source' => $data->source?->value,
            'type' => $data->type?->value,
            'city' => $data->city,
            'region' => $data->region,
            'followers' => $data->followers,
            'found_at' => $data->foundAt,
        ]);

        if ($lastContactedAt !== null) {
            $lead->last_contacted_at = $lastContactedAt;
        }

        $lead->save();

        return $lead->refresh();
    }

    public function updateStatus(TherapistLead $lead, TherapistLeadStatus $status, ?DateTimeInterface $lastContactedAt): TherapistLead
    {
        $lead->status = $status;

        if ($lastContactedAt !== null) {
            $lead->last_contacted_at = $lastContactedAt;
        }

        $lead->save();

        return $lead->refresh();
    }

    public function updateFollowUpDate(TherapistLead $lead, ?string $followUpDate): TherapistLead
    {
        $lead->follow_up_date = $followUpDate;
        $lead->save();

        return $lead->refresh();
    }

    public function createImported(TherapistLeadImportRowData $row, string $importBatch): TherapistLead
    {
        return TherapistLead::query()->create([
            'name' => (string) $row->name,
            'phone' => $row->phone,
            'phone_digits' => $row->phoneDigits,
            'instagram_handle' => $row->instagramHandle,
            'email' => $row->email,
            'website' => $row->website,
            'status' => TherapistLeadStatus::NotContacted->value,
            'notes' => $row->notes,
            'source' => $row->source?->value,
            'type' => $row->type?->value,
            'city' => $row->city,
            'region' => $row->region,
            'followers' => $row->followers,
            'found_at' => $row->foundAt,
            'external_id' => $row->externalId,
            'import_batch' => $importBatch,
        ]);
    }

    public function fillEmptyFields(TherapistLead $lead, array $values): bool
    {
        $changes = [];

        foreach ($values as $attribute => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $current = $lead->getRawOriginal($attribute);

            if ($current === null || (is_string($current) && trim($current) === '')) {
                $changes[$attribute] = $value;
            }
        }

        if ($changes === []) {
            return false;
        }

        $lead->fill($changes);
        $lead->save();

        return true;
    }

    public function findByPhoneDigits(array $phoneDigits): Collection
    {
        $keys = array_values(array_unique(array_filter($phoneDigits, static fn (string $value): bool => $value !== '')));

        if ($keys === []) {
            return new Collection;
        }

        return TherapistLead::query()
            ->whereIn('phone_digits', $keys)
            ->get()
            ->keyBy('phone_digits')
            ->toBase();
    }

    public function findByInstagramHandles(array $instagramHandles): Collection
    {
        $keys = array_values(array_unique(array_filter($instagramHandles, static fn (string $value): bool => $value !== '')));

        if ($keys === []) {
            return new Collection;
        }

        return TherapistLead::query()
            ->whereIn('instagram_handle', $keys)
            ->get()
            ->keyBy('instagram_handle')
            ->toBase();
    }

    public function findByEmails(array $emails): Collection
    {
        $keys = array_values(array_unique(array_filter($emails, static fn (string $value): bool => $value !== '')));

        if ($keys === []) {
            return new Collection;
        }

        return TherapistLead::query()
            ->whereIn('email', $keys)
            ->get()
            ->keyBy('email')
            ->toBase();
    }

    public function therapistPhoneKeysAmong(array $comparableKeys): array
    {
        $keys = array_values(array_unique(array_filter($comparableKeys, static fn (string $value): bool => $value !== '')));

        if ($keys === []) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::Therapist->value)
            ->whereIn('phone_normalized', $keys)
            ->distinct()
            ->pluck('phone_normalized')
            ->map(static fn (mixed $key): string => (string) $key)
            ->values()
            ->all();
    }

    public function therapistEmailsAmong(array $emails): array
    {
        $keys = array_values(array_unique(array_filter(
            array_map(static fn (string $value): string => mb_strtolower(trim($value)), $emails),
            static fn (string $value): bool => $value !== '',
        )));

        if ($keys === []) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::Therapist->value)
            ->whereIn(DB::raw('LOWER(email)'), $keys)
            ->pluck('email')
            ->map(static fn (mixed $email): string => mb_strtolower((string) $email))
            ->unique()
            ->values()
            ->all();
    }

    public function bulkUpdateStatus(array $ids, TherapistLeadStatus $status, DateTimeInterface $contactedAt): int
    {
        if ($ids === []) {
            return 0;
        }

        return TherapistLead::query()
            ->whereKey($ids)
            ->where('status', '!=', $status->value)
            ->update([
                'status' => $status->value,
                'last_contacted_at' => $contactedAt,
                'updated_at' => now(),
            ]);
    }

    public function bulkUpdateFollowUpDate(array $ids, ?string $followUpDate): int
    {
        if ($ids === []) {
            return 0;
        }

        return TherapistLead::query()
            ->whereKey($ids)
            ->update([
                'follow_up_date' => $followUpDate,
                'updated_at' => now(),
            ]);
    }

    public function deleteMany(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return TherapistLead::query()->whereKey($ids)->delete();
    }

    public function delete(int $id): bool
    {
        $lead = $this->find($id);

        if ($lead === null) {
            return false;
        }

        return (bool) $lead->delete();
    }

    public function stats(): TherapistLeadStatsData
    {
        $today = CarbonImmutable::today();
        $newSince = $this->newSince();
        $openStatuses = array_map(static fn (TherapistLeadStatus $status): string => $status->value, self::OPEN_STATUSES);
        $openPlaceholders = implode(', ', array_fill(0, count($openStatuses), '?'));

        $row = DB::table('therapist_leads')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE created_at >= ?) AS new_this_week', [$newSince])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS contacted', [TherapistLeadStatus::Contacted->value])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS interested', [TherapistLeadStatus::Interested->value])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS subscribed', [TherapistLeadStatus::Subscribed->value])
            ->selectRaw(
                "COUNT(*) FILTER (WHERE follow_up_date < ? AND status IN ({$openPlaceholders})) AS overdue",
                [$today->toDateString(), ...$openStatuses],
            )
            ->first();

        return new TherapistLeadStatsData(
            total: (int) ($row->total ?? 0),
            newThisWeek: (int) ($row->new_this_week ?? 0),
            contacted: (int) ($row->contacted ?? 0),
            interested: (int) ($row->interested ?? 0),
            subscribed: (int) ($row->subscribed ?? 0),
            overdue: (int) ($row->overdue ?? 0),
        );
    }

    public function regionOptions(): array
    {
        return TherapistLead::query()
            ->whereNotNull('region')
            ->where('region', '!=', '')
            ->distinct()
            ->orderBy('region')
            ->pluck('region')
            ->map(static fn (mixed $region): string => (string) $region)
            ->all();
    }

    public function importBatchOptions(): array
    {
        return TherapistLead::query()
            ->whereNotNull('import_batch')
            ->distinct()
            ->orderByDesc('import_batch')
            ->pluck('import_batch')
            ->map(static fn (mixed $batch): string => (string) $batch)
            ->all();
    }

    /**
     * Links still-unlinked leads whose phone matches the therapist user. users.phone is
     * international (+961...), users.phone_normalized is the national number, and a lead
     * may have been typed either way, so a lead matches on equality with the international
     * digits or on ending with the national number (7 digits or more).
     * Leads without a phone (Instagram only) are never linked.
     * Never overwrites an existing link. Returns the number of leads linked.
     */
    public function linkConvertedUserByPhone(string $internationalDigits, string $nationalDigits, int $userId): int
    {
        if ($internationalDigits === '' && strlen($nationalDigits) < 7) {
            return 0;
        }

        return TherapistLead::query()
            ->whereNull('converted_user_id')
            ->whereNotNull('phone_digits')
            ->where('phone_digits', '!=', '')
            ->where(function (Builder $query) use ($internationalDigits, $nationalDigits): void {
                if ($internationalDigits !== '') {
                    $query->orWhere('phone_digits', $internationalDigits);
                }

                if (strlen($nationalDigits) >= 7) {
                    $query->orWhere('phone_digits', 'like', '%'.$nationalDigits);
                }
            })
            ->update(['converted_user_id' => $userId]);
    }

    /**
     * Unlinked leads paired with the therapist user whose phone matches (same rule as above).
     * Leads without a phone are left out.
     */
    public function matchableUnlinkedLeads(): Collection
    {
        return DB::table('therapist_leads')
            ->join('users', function ($join): void {
                $join->whereRaw("regexp_replace(COALESCE(users.phone, ''), '\\D', '', 'g') = therapist_leads.phone_digits")
                    ->orWhereRaw("(length(COALESCE(users.phone_normalized, '')) >= 7 AND therapist_leads.phone_digits LIKE '%' || regexp_replace(users.phone_normalized, '\\D', '', 'g'))");
            })
            ->where('users.role', UserRole::Therapist->value)
            ->whereNull('users.deleted_at')
            ->whereNull('therapist_leads.converted_user_id')
            ->whereNotNull('therapist_leads.phone_digits')
            ->where('therapist_leads.phone_digits', '!=', '')
            ->get(['therapist_leads.id as lead_id', 'users.id as user_id']);
    }

    public function linkLead(int $leadId, int $userId): bool
    {
        return TherapistLead::query()
            ->whereKey($leadId)
            ->whereNull('converted_user_id')
            ->update(['converted_user_id' => $userId]) > 0;
    }

    /**
     * @return Builder<TherapistLead>
     */
    private function filteredQuery(TherapistLeadFilterData $filters): Builder
    {
        $query = TherapistLead::query();

        if ($filters->search !== null && trim($filters->search) !== '') {
            $term = trim($filters->search);
            $like = '%'.$this->escapeLike($term).'%';
            $digits = preg_replace('/\D+/', '', $term) ?? '';
            $handle = mb_strtolower(ltrim($term, '@'));

            $query->where(function (Builder $builder) use ($like, $digits, $handle): void {
                $builder->where('name', 'ilike', $like)
                    ->orWhere('city', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like);

                if ($handle !== '') {
                    $builder->orWhere('instagram_handle', 'like', '%'.$this->escapeLike($handle).'%');
                }

                if ($digits !== '') {
                    $builder->orWhere('phone_digits', 'like', '%'.$digits.'%');
                }
            });
        }

        if ($filters->status !== null) {
            $query->where('status', $filters->status->value);
        }

        if ($filters->source !== null) {
            $query->where('source', $filters->source->value);
        }

        if ($filters->type !== null) {
            $query->where('type', $filters->type->value);
        }

        if ($filters->region !== null && $filters->region !== '') {
            $query->where('region', $filters->region);
        }

        if ($filters->importBatch !== null && $filters->importBatch !== '') {
            $query->where('import_batch', $filters->importBatch);
        }

        if ($filters->contactMethod === TherapistLeadContactMethod::Phone) {
            $query->whereNotNull('phone_digits');
        } elseif ($filters->contactMethod === TherapistLeadContactMethod::InstagramOnly) {
            $query->whereNull('phone_digits')->whereNotNull('instagram_handle');
        } elseif ($filters->contactMethod === TherapistLeadContactMethod::EmailOnly) {
            $query->whereNull('phone_digits')->whereNull('instagram_handle')->whereNotNull('email');
        }

        if ($filters->newThisWeek) {
            $query->where('created_at', '>=', $this->newSince());
        }

        if ($filters->overdueOnly) {
            $query
                ->whereDate('follow_up_date', '<', now()->toDateString())
                ->whereIn('status', array_map(static fn (TherapistLeadStatus $status): string => $status->value, self::OPEN_STATUSES));
        }

        return $query;
    }

    /**
     * @param  Builder<TherapistLead>  $query
     */
    private function applySort(Builder $query, TherapistLeadFilterData $filters): void
    {
        if ($filters->sort === null) {
            $this->applyDefaultOrder($query);

            return;
        }

        $direction = $filters->direction === TherapistLeadFilterData::DIRECTION_DESC ? 'DESC' : 'ASC';

        match ($filters->sort) {
            TherapistLeadSortColumn::Name => $query->orderByRaw("LOWER(name) {$direction}"),
            TherapistLeadSortColumn::Followers => $query->orderByRaw("followers {$direction} NULLS LAST"),
            TherapistLeadSortColumn::FoundAt => $query->orderByRaw("found_at {$direction} NULLS LAST"),
            TherapistLeadSortColumn::FollowUpDate => $query->orderByRaw("follow_up_date {$direction} NULLS LAST"),
            TherapistLeadSortColumn::Status => $this->orderByStatusPipeline($query, $direction),
        };

        $query->orderBy('id', $direction);
    }

    /**
     * Status sorts in pipeline order (Not contacted first), not alphabetically.
     *
     * @param  Builder<TherapistLead>  $query
     */
    private function orderByStatusPipeline(Builder $query, string $direction): void
    {
        $cases = TherapistLeadStatus::cases();
        $whens = implode(' ', array_map(static fn (int $index): string => "WHEN ? THEN {$index}", array_keys($cases)));

        $query->orderByRaw(
            "CASE status {$whens} ELSE ".count($cases)." END {$direction}",
            array_map(static fn (TherapistLeadStatus $status): string => $status->value, $cases),
        );
    }

    /**
     * @param  Builder<TherapistLead>  $query
     */
    private function applyDefaultOrder(Builder $query): void
    {
        $query
            ->orderByRaw('follow_up_date ASC NULLS LAST')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<TherapistLead>  $query
     * @return Builder<TherapistLead>
     */
    private function excluding(Builder $query, ?int $excludeLeadId): Builder
    {
        if ($excludeLeadId !== null && $excludeLeadId > 0) {
            $query->where('id', '!=', $excludeLeadId);
        }

        return $query;
    }

    /**
     * Start of the "New this week" window, shared by the stat card and the list filter.
     */
    private function newSince(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(max(1, (int) config('therapist_leads.new_this_week_days', 7)));
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

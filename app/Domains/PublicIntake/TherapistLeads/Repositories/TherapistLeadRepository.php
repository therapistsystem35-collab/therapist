<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Repositories;

use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class TherapistLeadRepository
{
    public function paginate(
        TherapistLeadFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->filteredQuery($filters)->paginate(
            perPage: $perPage,
            pageName: 'leadsPage',
            page: $page,
        );
    }

    public function find(int $id): ?TherapistLead
    {
        return TherapistLead::query()->find($id);
    }

    public function existsByPhoneDigits(string $phoneDigits, ?int $excludeLeadId = null): bool
    {
        if ($phoneDigits === '') {
            return false;
        }

        $query = TherapistLead::query()->where('phone_digits', $phoneDigits);

        if ($excludeLeadId !== null && $excludeLeadId > 0) {
            $query->where('id', '!=', $excludeLeadId);
        }

        return $query->exists();
    }

    public function create(
        CreateTherapistLeadData $data,
        string $normalizedPhone,
        string $phoneDigits,
        ?\DateTimeInterface $lastContactedAt,
    ): TherapistLead {
        return TherapistLead::query()->create([
            'name' => $data->name,
            'phone' => $normalizedPhone,
            'phone_digits' => $phoneDigits,
            'status' => $data->status->value,
            'notes' => $data->notes,
            'follow_up_date' => $data->followUpDate,
            'last_contacted_at' => $lastContactedAt,
            'source' => $data->source?->value,
        ]);
    }

    public function update(
        TherapistLead $lead,
        UpdateTherapistLeadData $data,
        string $normalizedPhone,
        string $phoneDigits,
        ?\DateTimeInterface $lastContactedAt,
    ): TherapistLead {
        $lead->fill([
            'name' => $data->name,
            'phone' => $normalizedPhone,
            'phone_digits' => $phoneDigits,
            'status' => $data->status->value,
            'notes' => $data->notes,
            'follow_up_date' => $data->followUpDate,
            'source' => $data->source?->value,
        ]);

        if ($lastContactedAt !== null) {
            $lead->last_contacted_at = $lastContactedAt;
        }

        $lead->save();

        return $lead->refresh();
    }

    /**
     * Links still-unlinked leads whose phone matches the therapist user. users.phone is
     * international (+961...), users.phone_normalized is the national number, and a lead
     * may have been typed either way, so a lead matches on equality with the international
     * digits or on ending with the national number (7 digits or more).
     * Never overwrites an existing link. Returns the number of leads linked.
     */
    public function linkConvertedUserByPhone(string $internationalDigits, string $nationalDigits, int $userId): int
    {
        if ($internationalDigits === '' && strlen($nationalDigits) < 7) {
            return 0;
        }

        return TherapistLead::query()
            ->whereNull('converted_user_id')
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
     *
     * @return \Illuminate\Support\Collection<int, object{lead_id: int, user_id: int}>
     */
    public function matchableUnlinkedLeads(): \Illuminate\Support\Collection
    {
        return \Illuminate\Support\Facades\DB::table('therapist_leads')
            ->join('users', function ($join): void {
                $join->whereRaw("regexp_replace(COALESCE(users.phone, ''), '\\D', '', 'g') = therapist_leads.phone_digits")
                    ->orWhereRaw("(length(COALESCE(users.phone_normalized, '')) >= 7 AND therapist_leads.phone_digits LIKE '%' || regexp_replace(users.phone_normalized, '\\D', '', 'g'))");
            })
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at')
            ->whereNull('therapist_leads.converted_user_id')
            ->get(['therapist_leads.id as lead_id', 'users.id as user_id']);
    }

    public function linkLead(int $leadId, int $userId): bool
    {
        return TherapistLead::query()
            ->whereKey($leadId)
            ->whereNull('converted_user_id')
            ->update(['converted_user_id' => $userId]) > 0;
    }

    public function delete(int $id): bool
    {
        $lead = $this->find($id);

        if ($lead === null) {
            return false;
        }

        return (bool) $lead->delete();
    }

    private function filteredQuery(TherapistLeadFilterData $filters): Builder
    {
        $query = TherapistLead::query();

        if ($filters->search !== null && $filters->search !== '') {
            $term = $filters->search;
            $digits = preg_replace('/\D+/', '', $term) ?? '';

            $query->where(function (Builder $builder) use ($term, $digits): void {
                $builder->where('name', 'ilike', '%'.$term.'%');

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

        if ($filters->overdueOnly) {
            $query
                ->whereDate('follow_up_date', '<', now()->toDateString())
                ->whereIn('status', [
                    TherapistLeadStatus::NotContacted->value,
                    TherapistLeadStatus::Contacted->value,
                    TherapistLeadStatus::Interested->value,
                    TherapistLeadStatus::FollowUpLater->value,
                ]);
        }

        return $query
            ->orderByRaw('follow_up_date ASC NULLS LAST')
            ->orderByDesc('created_at');
    }
}

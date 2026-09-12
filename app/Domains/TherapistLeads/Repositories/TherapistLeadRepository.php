<?php

declare(strict_types=1);

namespace App\Domains\TherapistLeads\Repositories;

use App\Domains\TherapistLeads\DTOs\CreateTherapistLeadData;
use App\Domains\TherapistLeads\DTOs\TherapistLeadFilterData;
use App\Domains\TherapistLeads\DTOs\UpdateTherapistLeadData;
use App\Domains\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\TherapistLeads\Models\TherapistLead;
use App\Domains\TherapistLeads\Repositories\Contracts\ITherapistLeadRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class TherapistLeadRepository implements ITherapistLeadRepository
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

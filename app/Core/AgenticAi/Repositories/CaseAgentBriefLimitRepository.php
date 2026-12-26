<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\DTO\CaseAgentBriefLimitFilterData;
use App\Core\AgenticAi\DTO\CaseAgentBriefLimitRowData;
use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\Support\EncryptedId;
use App\Core\Support\Like;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CaseAgentBriefLimitRepository
{
    public function find(int $id): ?CaseAgentBriefLimit
    {
        return CaseAgentBriefLimit::query()->find($id);
    }

    public function findForTherapist(int $therapistUserId): ?CaseAgentBriefLimit
    {
        return CaseAgentBriefLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findActiveForTherapist(int $therapistUserId): ?CaseAgentBriefLimit
    {
        return CaseAgentBriefLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', CaseAgentBriefLimitStatus::Active)
            ->first();
    }

    public function existsForTherapist(int $therapistUserId): bool
    {
        return CaseAgentBriefLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function create(int $therapistUserId, int $requestLimit): CaseAgentBriefLimit
    {
        return CaseAgentBriefLimit::query()->create([
            'therapist_id' => $therapistUserId,
            'request_limit' => $requestLimit,
            'status' => CaseAgentBriefLimitStatus::Active,
        ]);
    }

    public function updateLimit(CaseAgentBriefLimit $limit, int $requestLimit): CaseAgentBriefLimit
    {
        $limit->update([
            'request_limit' => $requestLimit,
        ]);

        return $limit->fresh() ?? $limit;
    }

    public function updateStatus(CaseAgentBriefLimit $limit, CaseAgentBriefLimitStatus $status): CaseAgentBriefLimit
    {
        $limit->update([
            'status' => $status,
        ]);

        return $limit->fresh() ?? $limit;
    }

    /**
     * @return list<int>
     */
    public function eligibleTherapistUserIds(): array
    {
        return User::query()
            ->where('role', UserRole::Therapist)
            ->where('is_active', true)
            ->whereHas('therapistProfile', static function ($query): void {
                $query->where('type', TherapistType::PhysicalTherapist);
            })
            ->whereNotIn('id', CaseAgentBriefLimit::query()->select('therapist_id'))
            ->orderBy('id')
            ->limit(500)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function eligibleTherapistOptions(): array
    {
        return User::query()
            ->where('role', UserRole::Therapist)
            ->where('is_active', true)
            ->whereHas('therapistProfile', static function ($query): void {
                $query->where('type', TherapistType::PhysicalTherapist);
            })
            ->whereNotIn('id', CaseAgentBriefLimit::query()->select('therapist_id'))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(500)
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->map(static function (User $user): array {
                $name = trim($user->fullName());
                $email = (string) $user->email;

                return [
                    'id' => EncryptedId::encode((int) $user->id),
                    'label' => $name !== '' && $email !== ''
                        ? $name.' · '.$email
                        : ($email !== '' ? $email : 'User #'.$user->id),
                ];
            })
            ->all();
    }

    /**
     * @return LengthAwarePaginator<int, CaseAgentBriefLimitRowData>
     */
    public function paginate(CaseAgentBriefLimitFilterData $filter, int $page, int $perPage): LengthAwarePaginator
    {
        $query = CaseAgentBriefLimit::query()
            ->select([
                'case_agent_brief_limits.id',
                'case_agent_brief_limits.therapist_id',
                'case_agent_brief_limits.request_limit',
                'case_agent_brief_limits.status',
                'users.first_name',
                'users.last_name',
                'users.email',
                DB::raw('COALESCE(case_agent_brief_usages.used_count, 0) as used_count'),
            ])
            ->join('users', 'users.id', '=', 'case_agent_brief_limits.therapist_id')
            ->leftJoin('case_agent_brief_usages', 'case_agent_brief_usages.therapist_id', '=', 'case_agent_brief_limits.therapist_id');

        if ($filter->status instanceof CaseAgentBriefLimitStatus) {
            $query->where('case_agent_brief_limits.status', $filter->status);
        }

        $search = trim((string) $filter->search);

        if ($search !== '') {
            $like = Like::contains(mb_strtolower($search));
            $query->where(function (Builder $inner) use ($like): void {
                $inner->whereRaw('LOWER(users.first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like]);
            });
        }

        return $query
            ->orderByDesc('case_agent_brief_limits.id')
            ->paginate($perPage, ['*'], 'briefLimitsPage', $page)
            ->through(function (CaseAgentBriefLimit $row): CaseAgentBriefLimitRowData {
                $status = $row->status instanceof CaseAgentBriefLimitStatus
                    ? $row->status
                    : CaseAgentBriefLimitStatus::tryFrom((string) $row->status) ?? CaseAgentBriefLimitStatus::Inactive;
                $name = trim(((string) $row->getAttribute('first_name')).' '.((string) $row->getAttribute('last_name')));

                return new CaseAgentBriefLimitRowData(
                    id: EncryptedId::encode((int) $row->id),
                    therapistName: $name !== '' ? $name : 'Therapist #'.(int) $row->therapist_id,
                    therapistEmail: (string) $row->getAttribute('email'),
                    used: (int) $row->getAttribute('used_count'),
                    requestLimit: (int) $row->request_limit,
                    status: $status->value,
                    statusLabel: $status->label(),
                );
            });
    }
}

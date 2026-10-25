<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use Illuminate\Support\Facades\DB;

final class AdminAnalyticsRepository implements IAdminAnalyticsRepository
{
    /** Soft cap for the therapist filter dropdown (SQL LIMIT). */
    public const int THERAPIST_FILTER_OPTIONS_MAX = 200;

    public function filterOptions(): array
    {
        $plans = DB::table('subscription_plans')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])
            ->all();

        $therapists = DB::table('users')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at')
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('users.id')
            ->limit(self::THERAPIST_FILTER_OPTIONS_MAX)
            ->get(['users.id', 'users.first_name', 'users.last_name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => trim((string) $row->first_name.' '.(string) $row->last_name),
            ])
            ->all();

        return ['plans' => $plans, 'therapists' => $therapists];
    }
}

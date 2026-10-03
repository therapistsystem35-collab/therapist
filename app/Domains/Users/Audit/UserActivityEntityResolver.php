<?php

declare(strict_types=1);

namespace App\Domains\Users\Audit;

use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

final class UserActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'user';
    }

    public function entityTypes(): array
    {
        return ['users', 'user', User::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('users as u')->whereIn('u.id', $ids)
            ->get(['u.id', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email', 'u.deleted_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => 'person', 'name' => $this->personName($row),
                'deleted' => $row->deleted_at !== null,
            ])->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation;

use App\Core\Audit\Presentation\Contracts\ActivityEntityResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

abstract class AbstractActivityEntityResolver implements ActivityEntityResolver
{
    public function applySearch(Builder $query, string $likeTerm): void
    {
        // Most entity types have no searchable display fields.
    }

    public function url(int $id): ?string
    {
        return null;
    }

    public function referencedIds(Collection $logs): array
    {
        return [];
    }

    public static function personName(object $row): string
    {
        $name = trim(implode(' ', array_filter([
            trim((string) ($row->first_name ?? '')),
            trim((string) ($row->middle_name ?? '')),
            trim((string) ($row->last_name ?? '')),
        ])));

        return $name !== '' ? $name : (trim((string) ($row->email ?? '')) ?: 'Unknown person');
    }
}

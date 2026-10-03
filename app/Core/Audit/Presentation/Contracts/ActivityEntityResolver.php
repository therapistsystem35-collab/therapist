<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

interface ActivityEntityResolver
{
    public function canonicalType(): string;

    /** @return list<string> */
    public function entityTypes(): array;

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function resolve(array $ids): array;

    /** Add this entity's database-level search branch to an enclosing OR group. */
    public function applySearch(Builder $query, string $likeTerm): void;

    /** @param Collection<int, \App\Core\Audit\Models\AuditLog> $logs @return list<int> */
    public function referencedIds(Collection $logs): array;

    public function url(int $id): ?string;
}

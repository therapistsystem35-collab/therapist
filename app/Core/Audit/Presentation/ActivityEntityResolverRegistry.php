<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\Contracts\ActivityEntityResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ActivityEntityResolverRegistry
{
    /** @var array<string, ActivityEntityResolver> */
    private array $resolversByType = [];

    /** @var array<string, ActivityEntityResolver> */
    private array $resolversByCanonicalType = [];

    public function register(ActivityEntityResolver $resolver): void
    {
        $this->resolversByCanonicalType[$resolver->canonicalType()] = $resolver;

        foreach ($resolver->entityTypes() as $type) {
            $this->resolversByType[$type] = $resolver;
        }
    }

    public function canonicalType(string $type): string
    {
        return ($this->resolversByType[$type] ?? null)?->canonicalType()
            ?? ($type !== '' ? $type : 'record');
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function resolve(string $canonicalType, array $ids): array
    {
        return ($this->resolversByCanonicalType[$canonicalType] ?? null)?->resolve($ids) ?? [];
    }

    public function applySearch(Builder $query, string $likeTerm): void
    {
        foreach ($this->resolversByCanonicalType as $resolver) {
            $resolver->applySearch($query, $likeTerm);
        }
    }

    public function url(string $type, int $id): ?string
    {
        return ($this->resolversByType[$type] ?? null)?->url($id);
    }

    /** @param Collection<int, AuditLog> $logs @return array<string, list<int>> */
    public function referencedIds(Collection $logs): array
    {
        $references = [];
        foreach ($this->resolversByCanonicalType as $type => $resolver) {
            $ids = array_values(array_unique($resolver->referencedIds($logs)));
            if ($ids !== []) {
                $references[$type] = $ids;
            }
        }

        return $references;
    }
}

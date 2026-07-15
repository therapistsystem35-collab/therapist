<?php

declare(strict_types=1);

namespace App\Domains\Users\Interface\Services;

use Illuminate\Database\Eloquent\Builder;

interface INameSearchService
{
    /**
     * Apply tiered fuzzy name matching onto $query.
     *
     * Probes clones of $query (which must already carry ownership / status
     * filters) and short-circuits on the first tier that returns rows:
     * 1) exact/substring LIKE, 2) trigram similarity > 0.3, 3) phonetic.
     * Tiers 2–3 also order by similarity score descending.
     */
    public function apply(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): Builder;

    /**
     * Winning name-match tier under the current query constraints, or null.
     *
     * Exposed so callers can OR exact email/phone branches beside the
     * name group without double-applying filters.
     */
    public function resolveMatchingTier(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): ?int;

    /**
     * Apply predicates for a known tier (no probing).
     */
    public function applyTier(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
        int $tier,
    ): Builder;

    /**
     * Order by GREATEST(similarity(...)) DESC for trigram / phonetic tiers.
     */
    public function applyScoreOrdering(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): Builder;
}

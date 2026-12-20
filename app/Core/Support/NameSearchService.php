<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Name search over users, in tiers: contains (1), trigram similarity (2), phonetic (3).
 *
 * Tiers 1 and 2 are written so the users trigram indexes can answer them (see the migrations
 * 2026_07_15_000001 and 2026_12_19_000001): ILIKE on the bare column instead of LOWER(column) LIKE,
 * the "%" operator next to similarity(), and the full names built with "||" exactly as indexed.
 */
class NameSearchService
{
    /** Equal to the pg_trgm.similarity_threshold default (0.3) that the "%" operator uses. */
    private const float SIMILARITY_THRESHOLD = 0.3;

    public function apply(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): Builder {
        $term = trim($rawTerm);

        if ($term === '') {
            return $query;
        }

        $tier = $this->resolveMatchingTier($query, $columnPrefix, $term, $includeMiddleName);

        if ($tier === null) {
            return $query->whereRaw('0 = 1');
        }

        $this->applyTier($query, $columnPrefix, $term, $includeMiddleName, $tier);

        if ($tier >= 2) {
            $this->applyScoreOrdering($query, $columnPrefix, $term, $includeMiddleName);
        }

        return $query;
    }

    public function resolveMatchingTier(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): ?int {
        $term = trim($rawTerm);

        if ($term === '') {
            return null;
        }

        foreach ([1, 2, 3] as $tier) {
            $probe = clone $query;
            $this->applyTier($probe, $columnPrefix, $term, $includeMiddleName, $tier);

            if ($probe->exists()) {
                return $tier;
            }
        }

        return null;
    }

    public function applyTier(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
        int $tier,
    ): Builder {
        $term = trim($rawTerm);

        return match ($tier) {
            1 => $query->where(function (Builder $q) use ($columnPrefix, $term, $includeMiddleName): void {
                $this->addExactPredicates($q, $columnPrefix, $term, $includeMiddleName);
            }),
            2 => $query->where(function (Builder $q) use ($columnPrefix, $term, $includeMiddleName): void {
                $this->addTrigramPredicates($q, $columnPrefix, $term, $includeMiddleName);
            }),
            3 => $query->where(function (Builder $q) use ($columnPrefix, $term): void {
                $this->addPhoneticPredicates($q, $columnPrefix, $term);
            }),
            default => $query->whereRaw('0 = 1'),
        };
    }

    public function applyScoreOrdering(
        Builder $query,
        string $columnPrefix,
        string $rawTerm,
        bool $includeMiddleName,
    ): Builder {
        $term = trim($rawTerm);
        $expr = $this->greatestSimilarityExpression($columnPrefix, $includeMiddleName);
        $placeholderCount = substr_count($expr, '?');
        $bindings = array_fill(0, $placeholderCount, $term);

        return $query->orderByRaw("{$expr} DESC", $bindings);
    }

    private function addExactPredicates(
        Builder $q,
        string $prefix,
        string $term,
        bool $includeMiddleName,
    ): void {
        $like = Like::contains($term);

        foreach ($this->nameExpressions($prefix, $includeMiddleName) as $i => $expression) {
            $q->{$i === 0 ? 'whereRaw' : 'orWhereRaw'}("{$expression} ILIKE ?", [$like]);
        }
    }

    /**
     * "%" lets the trigram index find the candidates; similarity() keeps the threshold exact even if
     * the database's pg_trgm.similarity_threshold were set lower.
     */
    private function addTrigramPredicates(
        Builder $q,
        string $prefix,
        string $term,
        bool $includeMiddleName,
    ): void {
        $threshold = self::SIMILARITY_THRESHOLD;

        foreach ($this->nameExpressions($prefix, $includeMiddleName) as $i => $expression) {
            $q->{$i === 0 ? 'whereRaw' : 'orWhereRaw'}(
                "({$expression} % ? AND similarity({$expression}, ?) > ?)",
                [$term, $term, $threshold],
            );
        }
    }

    private function addPhoneticPredicates(Builder $q, string $prefix, string $term): void
    {
        $codes = NameMetaphone::searchCodes($term);

        if ($codes === []) {
            $q->whereRaw('0 = 1');

            return;
        }

        $column = "{$prefix}name_metaphone";

        $q->where(function (Builder $inner) use ($column, $codes): void {
            foreach ($codes as $code) {
                // Exact token or full-string equality.
                $inner->orWhere($column, '=', $code)
                    ->orWhereRaw("{$column} LIKE ?", [$code.' %'])
                    ->orWhereRaw("{$column} LIKE ?", ['% '.$code])
                    // Contraction: stored given-name code ends with search code
                    // (e.g. HSN ends with SN for "hsen" → "Hussein").
                    ->orWhereRaw(
                        "EXISTS (
                            SELECT 1
                            FROM unnest(string_to_array({$column}, ' ')) AS token
                            WHERE right(token, length(?)) = ?
                              AND char_length(token) BETWEEN char_length(?) AND char_length(?) + 2
                        )",
                        [$code, $code, $code, $code],
                    );
            }
        });
    }

    private function greatestSimilarityExpression(string $prefix, bool $includeMiddleName): string
    {
        $parts = array_map(
            static fn (string $expression): string => "similarity({$expression}, ?)",
            $this->nameExpressions($prefix, $includeMiddleName),
        );

        return 'GREATEST('.implode(', ', $parts).')';
    }

    /**
     * The searched name expressions. Keep them in step with the users trigram indexes: an expression
     * that differs from the indexed one by a single character is not served by its index.
     *
     * @return list<string>
     */
    private function nameExpressions(string $prefix, bool $includeMiddleName): array
    {
        $expressions = [
            "{$prefix}first_name",
            "{$prefix}last_name",
            "({$prefix}first_name || ' ' || {$prefix}last_name)",
        ];

        if ($includeMiddleName) {
            $expressions[] = "{$prefix}middle_name";
            $expressions[] = "({$prefix}first_name || ' ' || COALESCE({$prefix}middle_name, '') || ' ' || {$prefix}last_name)";
        }

        return $expressions;
    }
}

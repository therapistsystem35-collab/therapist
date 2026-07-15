<?php

declare(strict_types=1);

namespace App\Domains\Users\Services;

use App\Domains\Users\Interface\Services\INameSearchService;
use App\Domains\Users\Support\NameMetaphone;
use Illuminate\Database\Eloquent\Builder;

class NameSearchService implements INameSearchService
{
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
            3 => $query->where(function (Builder $q) use ($columnPrefix, $term, $includeMiddleName): void {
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
        $like = '%'.$term.'%';

        $q->whereRaw("LOWER({$prefix}first_name) LIKE LOWER(?)", [$like])
            ->orWhereRaw("LOWER({$prefix}last_name) LIKE LOWER(?)", [$like])
            ->orWhereRaw(
                "LOWER(CONCAT({$prefix}first_name, ' ', {$prefix}last_name)) LIKE LOWER(?)",
                [$like],
            );

        if ($includeMiddleName) {
            $q->orWhereRaw("LOWER(COALESCE({$prefix}middle_name, '')) LIKE LOWER(?)", [$like])
                ->orWhereRaw(
                    "LOWER(CONCAT({$prefix}first_name, ' ', COALESCE({$prefix}middle_name, ''), ' ', {$prefix}last_name)) LIKE LOWER(?)",
                    [$like],
                );
        }
    }

    private function addTrigramPredicates(
        Builder $q,
        string $prefix,
        string $term,
        bool $includeMiddleName,
    ): void {
        $threshold = self::SIMILARITY_THRESHOLD;

        $q->whereRaw("similarity({$prefix}first_name, ?) > ?", [$term, $threshold])
            ->orWhereRaw("similarity({$prefix}last_name, ?) > ?", [$term, $threshold])
            ->orWhereRaw(
                "similarity(CONCAT({$prefix}first_name, ' ', {$prefix}last_name), ?) > ?",
                [$term, $threshold],
            );

        if ($includeMiddleName) {
            $q->orWhereRaw(
                "similarity(COALESCE({$prefix}middle_name, ''), ?) > ?",
                [$term, $threshold],
            )->orWhereRaw(
                "similarity(CONCAT({$prefix}first_name, ' ', COALESCE({$prefix}middle_name, ''), ' ', {$prefix}last_name), ?) > ?",
                [$term, $threshold],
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
        $parts = [
            "similarity({$prefix}first_name, ?)",
            "similarity({$prefix}last_name, ?)",
            "similarity(CONCAT({$prefix}first_name, ' ', {$prefix}last_name), ?)",
        ];

        if ($includeMiddleName) {
            $parts[] = "similarity(COALESCE({$prefix}middle_name, ''), ?)";
            $parts[] = "similarity(CONCAT({$prefix}first_name, ' ', COALESCE({$prefix}middle_name, ''), ' ', {$prefix}last_name), ?)";
        }

        return 'GREATEST('.implode(', ', $parts).')';
    }
}

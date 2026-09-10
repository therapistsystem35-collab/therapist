<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class UserPhoneComparableQuery
{
    /**
     * Partial phone match mirroring PatientSearchService::matches() digit contains logic.
     */
    public static function applyPartialComparableMatch(Builder $query, string $searchComparable, string $column = 'phone_normalized'): void
    {
        $query->whereNotNull($column)
            ->where(function (Builder $inner) use ($searchComparable, $column): void {
                $inner->where($column, 'like', '%'.$searchComparable.'%')
                    ->orWhereRaw('? LIKE CONCAT(\'%\', '.$column.', \'%\')', [$searchComparable]);
            });
    }

    /**
     * Temporary migration safety net for rows not yet backfilled.
     *
     * Remove after phone_normalized is confirmed fully backfilled in production.
     */
    public static function firstNullComparableMatch(Builder $query, string $searchComparable): ?User
    {
        return $query
            ->whereNull('phone_normalized')
            ->whereNotNull('phone')
            ->get()
            ->first(
                static fn (User $user): bool => UserPhoneNormalized::fromRawPhone((string) $user->phone)
                    === $searchComparable,
            );
    }

    /**
     * Temporary migration safety net for partial searches over rows not yet backfilled.
     *
     * Remove after phone_normalized is confirmed fully backfilled in production.
     *
     * @return Collection<int, User>
     */
    public static function nullPartialComparableMatches(Builder $query, string $searchComparable): Collection
    {
        return $query
            ->whereNull('phone_normalized')
            ->whereNotNull('phone')
            ->get()
            ->filter(function (User $user) use ($searchComparable): bool {
                $storedComparable = UserPhoneNormalized::fromRawPhone((string) $user->phone);

                return $storedComparable !== null
                    && (
                        str_contains($storedComparable, $searchComparable)
                        || str_contains($searchComparable, $storedComparable)
                    );
            })
            ->values();
    }
}

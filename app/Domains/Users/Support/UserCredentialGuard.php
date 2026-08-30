<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Users\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class UserCredentialGuard
{
    public static function uniqueEmailRule(?int $ignoreUserId = null): Unique
    {
        $rule = Rule::unique('users', 'email');

        if ($ignoreUserId !== null) {
            $rule->ignore($ignoreUserId);
        }

        return $rule;
    }

    public static function uniquePhoneRule(?int $ignoreUserId = null): Unique
    {
        $rule = Rule::unique('users', 'phone');

        if ($ignoreUserId !== null) {
            $rule->ignore($ignoreUserId);
        }

        return $rule;
    }

    public static function emailIsReserved(string $email, ?int $ignoreUserId = null): bool
    {
        $normalized = strtolower(trim($email));

        if ($normalized === '') {
            return false;
        }

        return User::withTrashed()
            ->when($ignoreUserId !== null, static fn ($query) => $query->where('id', '!=', $ignoreUserId))
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->exists();
    }

    public static function phoneIsReserved(string $phone, ?int $ignoreUserId = null): bool
    {
        $normalized = self::normalizePhone($phone);

        if ($normalized === '') {
            return false;
        }

        return User::withTrashed()
            ->when($ignoreUserId !== null, static fn ($query) => $query->where('id', '!=', $ignoreUserId))
            ->whereNotNull('phone')
            ->get()
            ->contains(
                static fn (User $user): bool => self::normalizePhone((string) $user->phone) === $normalized,
            );
    }

    public static function findAuthenticatableByEmail(string $email): ?User
    {
        $normalized = trim($email);

        if ($normalized === '') {
            return null;
        }

        return User::query()->where('email', $normalized)->first();
    }

    public static function findAuthenticatableByPhone(string $input): ?User
    {
        $normalized = self::normalizePhone($input);

        if ($normalized === '') {
            return null;
        }

        $user = User::query()
            ->where(function ($query) use ($input, $normalized): void {
                $query->where('phone', $input)
                    ->orWhere('phone', app(PhoneE164Normalizer::class)->format($input))
                    ->orWhere('phone', ltrim($normalized, '+'));
            })
            ->first();

        if ($user !== null) {
            return $user;
        }

        return User::query()
            ->whereNotNull('phone')
            ->get()
            ->first(
                static fn (User $candidate): bool => self::normalizePhone((string) $candidate->phone) === $normalized,
            );
    }

    public static function normalizePhone(string $phone): string
    {
        return app(PhoneE164Normalizer::class)->comparable($phone);
    }
}

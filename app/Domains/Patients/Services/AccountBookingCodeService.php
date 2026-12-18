<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Support\PatientBookingCode;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * The booking code of a patient account (users row, role Patient only). Stored as an HMAC-SHA256 hash
 * (BOOKING_CODE_HASH_KEY, lookup and compare) plus an encrypted copy for display. Both columns are written
 * through Eloquent only: the encrypted cast does not apply to query builder updates.
 */
final class AccountBookingCodeService
{
    private const int MAX_TRIES = 10;

    /** Keyed hash of a normalized code. No fallback key: a missing key must stop booking. */
    public function hash(string $normalized): string
    {
        $key = (string) config('booking.code_hash_key');

        if (trim($key) === '') {
            throw new RuntimeException('BOOKING_CODE_HASH_KEY is not set. Set it in .env before using online booking.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }

    /** What the booking session keeps instead of the code: a hash of the stored hash. */
    public function fingerprint(?string $hash): string
    {
        return hash('sha256', (string) $hash);
    }

    /** A fresh random code: PatientBookingCode::length() characters of PatientBookingCode::ALPHABET (random_int). */
    public function draw(): string
    {
        $alphabet = PatientBookingCode::ALPHABET;
        $last = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0, $length = PatientBookingCode::length(); $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $last)];
        }

        return $code;
    }

    /**
     * Creates the code when the patient account has none. Returns the plain code when it made one, null when the
     * account already had one (or is not a patient). Safe to run twice at once: the row is locked and re-read, so a
     * stale model never overwrites a code another request just made.
     */
    public function assignIfMissing(User $user): ?string
    {
        if (! $user->isPatient() || filled($user->booking_code_hash)) {
            return null;
        }

        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            try {
                return DB::transaction(function () use ($user): ?string {
                    $fresh = User::query()->lockForUpdate()->find($user->getKey());

                    if ($fresh === null || filled($fresh->booking_code_hash)) {
                        if ($fresh !== null) {
                            $user->setRawAttributes($fresh->getAttributes(), true);
                        }

                        return null;
                    }

                    $plain = $this->draw();
                    $fresh->forceFill([
                        'booking_code_hash' => $this->hash($plain),
                        'booking_code_encrypted' => $plain,
                    ])->save();
                    $user->setRawAttributes($fresh->getAttributes(), true);

                    return $plain;
                });
            } catch (UniqueConstraintViolationException) {
                // Another account drew the same code between the check and the write: draw again.
            }
        }

        throw new RuntimeException('Could not draw a free booking code.');
    }

    /**
     * The one definition of an activated patient account: an activation link was used, or the account was claimed
     * (first login). Not the password (every patient row has a random one from creation) and not portal_enabled_at
     * (set when the link is sent, not when it is used).
     */
    public function isActivated(User $user): bool
    {
        if (! $user->isPatient()) {
            return false;
        }

        return $user->account_claimed_at !== null
            || AccountActivationToken::query()->where('user_id', $user->id)->whereNotNull('consumed_at')->exists();
    }

    /** Replaces the code: the old one stops working at once. Patient accounts only. */
    public function regenerate(User $user): string
    {
        if (! $user->isPatient()) {
            throw new LogicException('Only patient accounts have a booking code.');
        }

        return $this->store($user);
    }

    /**
     * Constant work: the input is hashed and compared for every call, also with no account.
     */
    public function verify(?User $user, string $input): bool
    {
        $normalized = BookingCodeInput::normalize($input);
        $hash = $this->hash($normalized);
        $stored = (string) ($user?->booking_code_hash ?? '');
        $stored = strlen($stored) === 64 ? $stored : str_repeat('0', 64);

        return hash_equals($stored, $hash) && $normalized !== '';
    }

    private function store(User $user): string
    {
        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            $plain = $this->draw();
            $hash = $this->hash($plain);

            // Collision guard only: the unique index stops a race, this skips a known clash.
            if (User::query()->where('booking_code_hash', $hash)->exists()) {
                continue;
            }

            $user->forceFill([
                'booking_code_hash' => $hash,
                'booking_code_encrypted' => $plain,
            ])->save();

            return $plain;
        }

        throw new RuntimeException('Could not draw a free booking code.');
    }
}

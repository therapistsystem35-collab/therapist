<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PatientBookingCode;
use App\Domains\Users\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The booking code moves from the patient file to the patient account (users row, role Patient only).
 * Adds a keyed hash (lookup, unique as a collision guard) and an encrypted copy (display), then gives a
 * code to every patient account that is activated: the account was claimed, or an activation link was used.
 * Drawing and hashing are inlined so the migration stays frozen when the app code changes.
 * Safe to repeat: only accounts without a hash get a code.
 */
return new class extends Migration
{
    private const int MAX_TRIES = 10;

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'booking_code_hash')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('booking_code_hash', 64)->nullable();
                $table->unique('booking_code_hash', 'users_booking_code_hash_unique');
            });
        }

        if (! Schema::hasColumn('users', 'booking_code_encrypted')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->text('booking_code_encrypted')->nullable();
            });
        }

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_booking_code_hash_unique');
            $table->dropColumn(['booking_code_hash', 'booking_code_encrypted']);
        });
    }

    private function backfill(): void
    {
        $query = DB::table('users')
            ->where('role', UserRole::Patient->value)
            ->whereNull('booking_code_hash')
            ->where(function ($q): void {
                // Activated: claimed, or an activation link was used. The password and portal_enabled_at say nothing.
                $q->whereNotNull('account_claimed_at')->orWhereExists(function ($sub): void {
                    $sub->select(DB::raw(1))
                        ->from('account_activation_tokens')
                        ->whereColumn('account_activation_tokens.user_id', 'users.id')
                        ->whereNotNull('account_activation_tokens.consumed_at');
                });
            });

        if (! (clone $query)->exists()) {
            return;
        }

        $key = (string) config('booking.code_hash_key');

        if (trim($key) === '') {
            throw new RuntimeException('BOOKING_CODE_HASH_KEY is not set. Set it in .env before running this migration.');
        }

        $query->chunkById(200, function ($users) use ($key): void {
            foreach ($users as $user) {
                [$plain, $hash] = $this->freeCode($key);

                DB::table('users')->where('id', $user->id)->update([
                    'booking_code_hash' => $hash,
                    'booking_code_encrypted' => Crypt::encryptString($plain),
                ]);
            }
        });
    }

    /** @return array{0: string, 1: string} */
    private function freeCode(string $key): array
    {
        $alphabet = PatientBookingCode::ALPHABET;
        $last = strlen($alphabet) - 1;

        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            $plain = '';

            for ($i = 0, $length = PatientBookingCode::length(); $i < $length; $i++) {
                $plain .= $alphabet[random_int(0, $last)];
            }

            $hash = hash_hmac('sha256', $plain, $key);

            if (! DB::table('users')->where('booking_code_hash', $hash)->exists()) {
                return [$plain, $hash];
            }
        }

        throw new RuntimeException('Could not draw a free booking code.');
    }
};

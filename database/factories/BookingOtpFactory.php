<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<BookingOtp>
 *
 * `code_hash` is a real Hash::make of a known test code, so verification tests
 * can assert both the happy path and a wrong code without reaching into the
 * hashing internals. BCRYPT_ROUNDS is 4 under test, so this stays cheap.
 */
class BookingOtpFactory extends Factory
{
    protected $model = BookingOtp::class;

    /** The plaintext behind the default `code_hash`. */
    public const string TEST_CODE = '123456';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'phone_hash' => bin2hex(random_bytes(32)),
            'code_hash' => Hash::make(self::TEST_CODE),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(BookingOtp::TTL_MINUTES),
            'verified_at' => null,
            'invalidated_at' => null,
            'created_at' => now(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'verified_at' => now(),
        ]);
    }

    public function invalidated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'invalidated_at' => now(),
        ]);
    }

    public function attemptsExhausted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'attempts' => BookingOtp::MAX_ATTEMPTS,
        ]);
    }

    public function forPhone(int $therapistUserId, string $phoneHash): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'phone_hash' => $phoneHash,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Models\BookingBlocklistEntry;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingBlocklistEntry>
 */
class BookingBlocklistEntryFactory extends Factory
{
    protected $model = BookingBlocklistEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'phone_hash' => bin2hex(random_bytes(32)),
            'note' => null,
            'created_by' => null,
            'created_at' => now(),
        ];
    }

    public function withNote(string $note = 'Repeated no-shows'): static
    {
        return $this->state(fn (array $attributes): array => ['note' => $note]);
    }

    public function forPhone(int $therapistUserId, string $phoneHash): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'phone_hash' => $phoneHash,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Owns the spec 5.1 defaults and creates the settings row lazily.
 */
final class BookingSettingsRepository
{
    /**
     * Spec 5.1 defaults for every column except `therapist_id` and `slug`.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'enabled' => false,
            'new_duration_min' => 60,
            'returning_duration_min' => 45,
            'buffer_min' => 0,
            'slot_step_min' => null,
            'min_notice_hours' => 3,
            'horizon_days' => 30,
            'daily_cap' => null,
            'response_window_hours' => (int) config('booking.response_window_hours', 12),
            'cancel_cutoff_hours' => 12,
            'strike_limit' => 2,
            'max_upcoming_per_phone' => 2,
            'notify_email' => true,
            'max_patient_changes' => 2,
        ];
    }

    public function findForTherapist(int $therapistId): ?BookingSettings
    {
        return BookingSettings::query()->where('therapist_id', $therapistId)->first();
    }

    /**
     * The row whose live slug is exactly `$slug`. Retired slugs are in the slug history, not here.
     */
    public function findBySlug(string $slug): ?BookingSettings
    {
        return BookingSettings::query()->whereRaw('lower(slug) = ?', [strtolower($slug)])->first();
    }

    /**
     * Returns the therapist's row, creating it with the spec defaults on first
     * access. `$initialSlug` is only used when the row is created. Safe under a
     * concurrent first access: the unique `therapist_id` makes the loser re-read.
     */
    public function getOrCreate(int $therapistId, string $initialSlug): BookingSettings
    {
        $existing = $this->findForTherapist($therapistId);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $created = BookingSettings::query()->create(array_merge($this->defaults(), [
                'therapist_id' => $therapistId,
                'slug' => $initialSlug,
            ]));
        } catch (UniqueConstraintViolationException) {
            // A parallel first access won the race for this therapist.
            $winner = $this->findForTherapist($therapistId);

            if ($winner === null) {
                throw new \RuntimeException('Booking settings could not be created. Please try again.');
            }

            return $winner;
        }

        return $created->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(BookingSettings $settings, array $attributes): BookingSettings
    {
        $settings->fill($attributes)->save();

        return $settings;
    }
}

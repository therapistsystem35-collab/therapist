<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Owns the spec 5.1 defaults and creates the settings row lazily.
 */
final class BookingSettingsRepository implements IBookingSettingsRepository
{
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
            'response_window_hours' => 24,
            'cancel_cutoff_hours' => 12,
            'strike_limit' => 2,
            'max_upcoming_per_phone' => 2,
            'intake_enabled' => true,
            'notify_email' => true,
        ];
    }

    public function findForTherapist(int $therapistId): ?BookingSettings
    {
        return BookingSettings::query()->where('therapist_id', $therapistId)->first();
    }

    public function findBySlug(string $slug): ?BookingSettings
    {
        return BookingSettings::query()->whereRaw('lower(slug) = ?', [strtolower($slug)])->first();
    }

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

    public function update(BookingSettings $settings, array $attributes): BookingSettings
    {
        $settings->fill($attributes)->save();

        return $settings;
    }
}

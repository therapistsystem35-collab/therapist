<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingSettings;

interface IBookingSettingsRepository
{
    /**
     * Spec 5.1 defaults for every column except `therapist_id` and `slug`.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    public function findForTherapist(int $therapistId): ?BookingSettings;

    /**
     * The row whose live slug is exactly `$slug`. Retired slugs are in the slug history, not here.
     */
    public function findBySlug(string $slug): ?BookingSettings;

    /**
     * Returns the therapist's row, creating it with the spec defaults on first
     * access. `$initialSlug` is only used when the row is created. Safe under a
     * concurrent first access: the unique `therapist_id` makes the loser re-read.
     */
    public function getOrCreate(int $therapistId, string $initialSlug): BookingSettings;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(BookingSettings $settings, array $attributes): BookingSettings;
}

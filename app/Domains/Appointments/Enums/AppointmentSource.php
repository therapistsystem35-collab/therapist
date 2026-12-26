<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * How an appointment came into existence (spec 16.9.1).
 *
 * - Manual: the therapist booked it in the Physio panel. Every appointment that
 *   existed before online booking is this, by column default.
 * - OnlineBooking: created by accepting a booking request, through the normal
 *   AppointmentService::create() path.
 *
 * Provenance is immutable: AppointmentRepository::update() strips `source`, the
 * same way it strips `status`, `therapist_id` and `timezone`. Strikes and the
 * per-phone upcoming limit only count online-origin appointments, so a rewritable
 * source would corrupt both.
 */
enum AppointmentSource: string
{
    case Manual = 'manual';
    case OnlineBooking = 'online_booking';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::OnlineBooking => 'Online booking',
        };
    }

    public function isOnlineBooking(): bool
    {
        return $this === self::OnlineBooking;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

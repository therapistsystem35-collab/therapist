<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Domains\Booking\Models\BookingSettings;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The clinic-wide booking settings form; the names are the 422 keys. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingSettingsFormData extends Data
{
    public function __construct(
        public bool $enabled,
        public int $newDurationMin,
        public int $returningDurationMin,
        public int $bufferMin,
        public int $minNoticeHours,
        public int $horizonDays,
        public int $cancelCutoffHours,
        public int $maxUpcomingPerPhone,
        public bool $notifyEmail,
        public int $maxPatientChanges,
    ) {}

    public static function forSettings(BookingSettings $settings): self
    {
        return new self(
            enabled: (bool) $settings->enabled,
            newDurationMin: (int) $settings->new_duration_min,
            returningDurationMin: (int) $settings->returning_duration_min,
            bufferMin: (int) $settings->buffer_min,
            minNoticeHours: (int) $settings->min_notice_hours,
            horizonDays: (int) $settings->horizon_days,
            cancelCutoffHours: (int) $settings->cancel_cutoff_hours,
            maxUpcomingPerPhone: (int) $settings->max_upcoming_per_phone,
            notifyEmail: (bool) $settings->notify_email,
            maxPatientChanges: (int) ($settings->max_patient_changes ?? 2),
        );
    }
}

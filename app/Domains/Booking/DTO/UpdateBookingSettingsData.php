<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Models\BookingSettings;

final readonly class UpdateBookingSettingsData
{
    public function __construct(
        public bool $enabled,
        public int $newDurationMin,
        public int $returningDurationMin,
        public int $bufferMin,
        public ?int $slotStepMin,
        public int $minNoticeHours,
        public int $horizonDays,
        public ?int $dailyCap,
        public int $responseWindowHours,
        public int $cancelCutoffHours,
        public int $strikeLimit,
        public int $maxUpcomingPerPhone,
        public bool $intakeEnabled,
        public bool $notifyEmail = true,
    ) {}

    /**
     * The settings as they are saved now, with the booking email toggle replaced.
     * Lets the Notifications card save only its own toggle through the same Action.
     */
    public static function fromSettings(BookingSettings $settings, bool $notifyEmail): self
    {
        return new self(
            enabled: (bool) $settings->enabled,
            newDurationMin: (int) $settings->new_duration_min,
            returningDurationMin: (int) $settings->returning_duration_min,
            bufferMin: (int) $settings->buffer_min,
            slotStepMin: $settings->slot_step_min,
            minNoticeHours: (int) $settings->min_notice_hours,
            horizonDays: (int) $settings->horizon_days,
            dailyCap: $settings->daily_cap,
            responseWindowHours: (int) $settings->response_window_hours,
            cancelCutoffHours: (int) $settings->cancel_cutoff_hours,
            strikeLimit: (int) $settings->strike_limit,
            maxUpcomingPerPhone: (int) $settings->max_upcoming_per_phone,
            intakeEnabled: (bool) $settings->intake_enabled,
            notifyEmail: $notifyEmail,
        );
    }

    /**
     * Column => value, in the shape the repository and the audit diff use.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'enabled' => $this->enabled,
            'new_duration_min' => $this->newDurationMin,
            'returning_duration_min' => $this->returningDurationMin,
            'buffer_min' => $this->bufferMin,
            'slot_step_min' => $this->slotStepMin,
            'min_notice_hours' => $this->minNoticeHours,
            'horizon_days' => $this->horizonDays,
            'daily_cap' => $this->dailyCap,
            'response_window_hours' => $this->responseWindowHours,
            'cancel_cutoff_hours' => $this->cancelCutoffHours,
            'strike_limit' => $this->strikeLimit,
            'max_upcoming_per_phone' => $this->maxUpcomingPerPhone,
            'intake_enabled' => $this->intakeEnabled,
            'notify_email' => $this->notifyEmail,
        ];
    }
}

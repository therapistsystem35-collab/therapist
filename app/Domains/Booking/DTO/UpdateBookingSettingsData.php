<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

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
        public string $approvalMode,
        public int $responseWindowHours,
        public int $cancelCutoffHours,
        public int $strikeLimit,
        public int $maxUpcomingPerPhone,
        public bool $intakeEnabled,
    ) {}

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
            'approval_mode' => $this->approvalMode,
            'response_window_hours' => $this->responseWindowHours,
            'cancel_cutoff_hours' => $this->cancelCutoffHours,
            'strike_limit' => $this->strikeLimit,
            'max_upcoming_per_phone' => $this->maxUpcomingPerPhone,
            'intake_enabled' => $this->intakeEnabled,
        ];
    }
}

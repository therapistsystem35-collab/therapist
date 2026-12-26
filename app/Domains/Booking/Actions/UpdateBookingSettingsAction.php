<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class UpdateBookingSettingsAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(UpdateBookingSettingsData $data): BookingSettings
    {
        $therapist = $this->therapist();

        $attributes = $this->validate($data);

        return DB::transaction(function () use ($therapist, $attributes): BookingSettings {
            $settings = $this->setup->bootstrap($therapist);

            if ($attributes['enabled'] === true) {
                $problems = $this->setup->enablingProblems($therapist);

                if ($problems !== []) {
                    throw ValidationException::withMessages(['enabled' => $problems]);
                }
            }

            $old = [];
            $new = [];

            foreach ($attributes as $field => $value) {
                $current = $settings->getAttribute($field);

                if ($current !== $value) {
                    $old[$field] = $current;
                    $new[$field] = $value;
                }
            }

            if ($new === []) {
                return $settings;
            }

            $this->settings->update($settings, $attributes);

            $this->audit($this->audit, AuditAction::BookingSettingsUpdated, $therapist, 'booking_settings', $settings->id, $old, $new);

            return $settings->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validate(UpdateBookingSettingsData $data): array
    {
        $attributes = $data->toAttributes();

        Validator::make($attributes, [
            'enabled' => ['boolean'],
            'new_duration_min' => ['required', 'integer', 'between:15,180', 'multiple_of:5'],
            'returning_duration_min' => ['required', 'integer', 'between:15,180', 'multiple_of:5'],
            'buffer_min' => ['required', 'integer', 'between:0,60'],
            'min_notice_hours' => ['required', 'integer', 'between:0,72'],
            'horizon_days' => ['required', 'integer', 'between:1,90'],
            'cancel_cutoff_hours' => ['required', 'integer', 'between:0,72'],
            'max_upcoming_per_phone' => ['required', 'integer', 'between:1,10'],
            'notify_email' => ['boolean'],
            'max_patient_changes' => ['sometimes', 'integer', 'between:0,10'],
        ], [
            'max_patient_changes.*' => __('booking.settings.errors.changes'),
            'new_duration_min.*' => __('booking.settings.errors.new_duration'),
            'returning_duration_min.*' => __('booking.settings.errors.returning_duration'),
            'buffer_min.*' => __('booking.settings.errors.buffer'),
            'min_notice_hours.*' => __('booking.settings.errors.notice'),
            'horizon_days.*' => __('booking.settings.errors.horizon'),
            'cancel_cutoff_hours.*' => __('booking.settings.errors.cutoff'),
            'max_upcoming_per_phone.*' => __('booking.settings.errors.upcoming'),
        ])->validate();

        return $attributes;
    }
}

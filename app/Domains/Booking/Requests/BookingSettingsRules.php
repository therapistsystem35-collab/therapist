<?php

declare(strict_types=1);

namespace App\Domains\Booking\Requests;

/**
 * The Booking tab of the physio settings (PhysioBookingSettingsController): the settings form with
 * its locations and weekly hours, and a time-off block (also its impact preview).
 */
final class BookingSettingsRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function settings(): array
    {
        return [
            'form' => ['required', 'array'],
            'form.enabled' => ['required', 'boolean'],
            'form.new_duration_min' => ['required', 'integer'],
            'form.returning_duration_min' => ['required', 'integer'],
            'form.buffer_min' => ['required', 'integer'],
            'form.min_notice_hours' => ['required', 'integer'],
            'form.horizon_days' => ['required', 'integer'],
            'form.cancel_cutoff_hours' => ['required', 'integer'],
            'form.max_upcoming_per_phone' => ['required', 'integer'],
            'form.notify_email' => ['required', 'boolean'],
            'form.max_patient_changes' => ['sometimes', 'required', 'integer'],
            'locations' => ['present', 'array'],
            'hours' => ['present', 'array'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function block(): array
    {
        return [
            'kind' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'start_time' => ['nullable', 'string'],
            'end_time' => ['nullable', 'string'],
            'location_id' => ['nullable', 'string'],
            'label' => ['nullable', 'string'],
        ];
    }
}

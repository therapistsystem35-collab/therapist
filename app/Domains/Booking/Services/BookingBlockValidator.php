<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Normalises and validates a block (spec 5.2, 16.4). Shared by the impact
 * preview and by CreateBookingBlockAction so both apply identical rules.
 */
final class BookingBlockValidator
{
    public const int MAX_RANGE_DAYS = 366;

    public function __construct(
        private readonly BookingLocationGuard $locationGuard,
        private readonly LocationSettingsRepository $locations,
    ) {}

    /**
     * @return array{start_date: string, end_date: string, start_time: ?string, end_time: ?string, therapist_location_id: ?int, label: ?string}
     */
    public function normalise(User $therapist, CreateBookingBlockData $data): array
    {
        $kind = $data->kind;
        $timed = $kind === CreateBookingBlockData::KIND_PARTIAL;

        // A timed block may end on a later date: then it is one stretch from the start date and time to
        // the end date and time (Monday 14:00 to Wednesday 10:00), not those hours on every day. Without an
        // end date it is part of one day, as before.
        $endDate = match (true) {
            $kind === CreateBookingBlockData::KIND_RANGE => $data->endDate,
            $timed && $data->endDate !== null && trim($data->endDate) !== '' => $data->endDate,
            default => $data->startDate,
        };

        $input = [
            'kind' => $kind,
            'start_date' => $data->startDate,
            'end_date' => $endDate,
            'start_time' => $kind === CreateBookingBlockData::KIND_PARTIAL ? $data->startTime : null,
            'end_time' => $kind === CreateBookingBlockData::KIND_PARTIAL ? $data->endTime : null,
            'label' => $data->label !== null && trim($data->label) !== '' ? trim($data->label) : null,
        ];

        $messages = [
            'kind.in' => __('booking.settings.errors.block_kind'),
            'start_date.required' => __('booking.settings.errors.block_start_required'),
            'start_date.date_format' => __('booking.settings.errors.block_start_format'),
            'end_date.required' => __('booking.settings.errors.block_end_required'),
            'end_date.date_format' => __('booking.settings.errors.block_end_format'),
            'end_date.after_or_equal' => __('booking.settings.errors.block_end_order'),
            'start_time.required' => __('booking.settings.errors.block_start_time_required'),
            'start_time.date_format' => __('booking.settings.errors.block_start_time_format'),
            'end_time.required' => __('booking.settings.errors.block_end_time_required'),
            'end_time.date_format' => __('booking.settings.errors.block_end_time_format'),
            'end_time.after' => __('booking.settings.errors.block_end_time_order'),
            'label.max' => __('booking.settings.errors.block_label'),
        ];

        $validated = Validator::make($input, [
            'kind' => ['required', 'in:'.implode(',', [
                CreateBookingBlockData::KIND_FULL_DAY,
                CreateBookingBlockData::KIND_RANGE,
                CreateBookingBlockData::KIND_PARTIAL,
            ])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'start_time' => [$kind === CreateBookingBlockData::KIND_PARTIAL ? 'required' : 'nullable', 'date_format:H:i'],
            // On one date the end time comes after the start time. Across dates any end time does, because
            // the end date is already later.
            'end_time' => [$timed ? 'required' : 'nullable', 'date_format:H:i', ...($endDate === $data->startDate ? ['after:start_time'] : [])],
            'label' => ['nullable', 'string', 'max:100'],
        ], $messages)->validate();

        $now = CarbonImmutable::now($this->timezoneFor($therapist));
        $start = CarbonImmutable::createFromFormat('Y-m-d', $validated['start_date'], $now->getTimezone())->startOfDay();
        $end = CarbonImmutable::createFromFormat('Y-m-d', $validated['end_date'], $now->getTimezone())->startOfDay();

        if ($end->lt($now->startOfDay())) {
            throw ValidationException::withMessages([
                'start_date' => __('booking.settings.errors.block_past'),
            ]);
        }

        if ($start->lt($now->startOfDay())) {
            throw ValidationException::withMessages([
                'start_date' => __('booking.settings.errors.block_start_past'),
            ]);
        }

        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages([
                'end_date' => __('booking.settings.errors.block_too_long'),
            ]);
        }

        if ($timed) {
            $blockEnd = CarbonImmutable::createFromFormat('Y-m-d H:i', $validated['end_date'].' '.$validated['end_time'], $now->getTimezone());
            if ($blockEnd->lte($now)) {
                throw ValidationException::withMessages([
                    'end_time' => __('booking.settings.errors.block_time_passed'),
                ]);
            }
        }

        $locationId = null;
        if ($data->locationId !== null && $data->locationId !== '') {
            $locationId = $this->locationGuard->assertOwned($therapist->id, $data->locationId, 'block_location_id')->id;
        }

        return [
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'start_time' => $validated['start_time'] ?? null,
            'end_time' => $validated['end_time'] ?? null,
            'therapist_location_id' => $locationId,
            'label' => $validated['label'] ?? null,
        ];
    }

    private function timezoneFor(User $therapist): string
    {
        $tz = $therapist->therapistProfile?->timezone;

        return is_string($tz) && $tz !== '' ? $tz : (string) config('app.timezone');
    }
}

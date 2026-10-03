<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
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
        private readonly ILocationSettingsRepository $locations,
    ) {}

    /**
     * @return array{start_date: string, end_date: string, start_time: ?string, end_time: ?string, therapist_location_id: ?int, label: ?string}
     */
    public function normalise(User $therapist, CreateBookingBlockData $data): array
    {
        $kind = $data->kind;

        $input = [
            'kind' => $kind,
            'start_date' => $data->startDate,
            'end_date' => $kind === CreateBookingBlockData::KIND_RANGE ? $data->endDate : $data->startDate,
            'start_time' => $kind === CreateBookingBlockData::KIND_PARTIAL ? $data->startTime : null,
            'end_time' => $kind === CreateBookingBlockData::KIND_PARTIAL ? $data->endTime : null,
            'label' => $data->label !== null && trim($data->label) !== '' ? trim($data->label) : null,
        ];

        $messages = [
            'kind.in' => 'Choose whether the block is a full day, a date range or part of a day.',
            'start_date.required' => 'Pick the date the block starts.',
            'start_date.date_format' => 'Pick the start date from the calendar.',
            'end_date.required' => 'Pick the date the block ends.',
            'end_date.date_format' => 'Pick the end date from the calendar.',
            'end_date.after_or_equal' => 'The end date cannot be before the start date. Pick a later end date.',
            'start_time.required' => 'Add a start time for a part of a day block.',
            'start_time.date_format' => 'Enter the start time as hours and minutes, for example 13:00.',
            'end_time.required' => 'Add an end time for a part of a day block.',
            'end_time.date_format' => 'Enter the end time as hours and minutes, for example 15:00.',
            'end_time.after' => 'The end time must be after the start time. Pick a later end time.',
            'label.max' => 'Keep the label under 100 characters.',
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
            'end_time' => [$kind === CreateBookingBlockData::KIND_PARTIAL ? 'required' : 'nullable', 'date_format:H:i', 'after:start_time'],
            'label' => ['nullable', 'string', 'max:100'],
        ], $messages)->validate();

        $now = CarbonImmutable::now($this->timezoneFor($therapist));
        $start = CarbonImmutable::createFromFormat('Y-m-d', $validated['start_date'], $now->getTimezone())->startOfDay();
        $end = CarbonImmutable::createFromFormat('Y-m-d', $validated['end_date'], $now->getTimezone())->startOfDay();

        if ($end->lt($now->startOfDay())) {
            throw ValidationException::withMessages([
                'start_date' => 'A block cannot be in the past. Pick today or a later date.',
            ]);
        }

        if ($start->lt($now->startOfDay())) {
            throw ValidationException::withMessages([
                'start_date' => 'A block cannot start in the past. Pick today or a later date.',
            ]);
        }

        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages([
                'end_date' => 'A block can cover at most one year. Pick an earlier end date or split it in two.',
            ]);
        }

        if ($kind === CreateBookingBlockData::KIND_PARTIAL) {
            $blockEnd = CarbonImmutable::createFromFormat('Y-m-d H:i', $validated['start_date'].' '.$validated['end_time'], $now->getTimezone());
            if ($blockEnd->lte($now)) {
                throw ValidationException::withMessages([
                    'end_time' => 'That time has already passed. Pick a time later today or a later date.',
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

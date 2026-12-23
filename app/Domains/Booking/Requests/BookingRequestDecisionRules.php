<?php

declare(strict_types=1);

namespace App\Domains\Booking\Requests;

use App\Domains\Booking\Enums\BookingRejectReason;

/**
 * Accept and reject bags of the booking requests sheet on the physio calendar (PhysioCalendarController).
 */
final class BookingRequestDecisionRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function accept(): array
    {
        return [
            'choice' => ['nullable', 'string'],
            'relationship' => ['nullable', 'string', 'max:100'],
            'relationship_note' => ['nullable', 'string', 'max:100'],
            'full_name' => ['nullable', 'string', 'max:150'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * Name rules themselves are the public page's (BookingPatientName), checked in the Action.
     *
     * A returning request sends no names, and one whose time stays sends no date and time.
     *
     * @return array<string, list<string>>
     */
    public static function details(): array
    {
        return [
            'full_name' => ['nullable', 'string', 'max:150'],
            'booking_for' => ['nullable', 'in:me,child,parent,other'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'date' => ['nullable', 'required_with:time', 'date_format:Y-m-d'],
            'time' => ['nullable', 'required_with:date', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function reject(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string'],
            'reason' => ['required', 'in:'.implode(',', BookingRejectReason::values())],
            'text' => ['nullable', 'string', 'max:'.BookingRejectReason::OTHER_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function times(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function propose(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ];
    }
}

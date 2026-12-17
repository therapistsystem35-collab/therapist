<?php

declare(strict_types=1);

namespace App\Domains\Booking\Requests;

/**
 * Bags of the patient portal "Book appointment" page (PatientBookingController). Ids are EncryptedId.
 */
final class PatientBookingRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function days(): array
    {
        return [
            'therapistId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function slots(): array
    {
        return [
            ...self::days(),
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * "Change time" on a confirmed booking: the new place, day and time at the same therapist.
     *
     * @return array<string, list<string>>
     */
    public static function change(): array
    {
        return [
            'locationId' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function store(): array
    {
        return [
            'therapistId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
            'patientId' => ['nullable', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'consent' => ['required', 'boolean'],
            'idempotencyKey' => ['required', 'uuid'],
        ];
    }
}

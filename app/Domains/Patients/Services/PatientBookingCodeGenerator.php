<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\Interface\Services\IPatientBookingCodeGenerator;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientBookingCode;
use RuntimeException;

/**
 * Random codes from random_int (a CSPRNG), PatientBookingCode::length() characters of PatientBookingCode::ALPHABET.
 * A clash with a code of the same therapist is drawn again; the unique index (therapist_id, booking_code)
 * stops the rare race between two saves.
 */
final class PatientBookingCodeGenerator implements IPatientBookingCodeGenerator
{
    private const int MAX_TRIES = 10;

    public function generateFor(int $therapistId): string
    {
        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            $code = $this->draw(PatientBookingCode::length());

            $taken = Patient::query()
                ->withTrashed()
                ->where('therapist_id', $therapistId)
                ->where('booking_code', $code)
                ->exists();

            if (! $taken) {
                return $code;
            }
        }

        throw new RuntimeException('Could not draw a free patient booking code.');
    }

    private function draw(int $length): string
    {
        $alphabet = PatientBookingCode::ALPHABET;
        $last = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $last)];
        }

        return $code;
    }
}

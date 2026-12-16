<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

/**
 * Makes the booking code of a new patient file (HUS-90).
 */
interface IPatientBookingCodeGenerator
{
    /**
     * A fresh code no file of this therapist holds, removed files included. Pure read: the caller stores it.
     */
    public function generateFor(int $therapistId): string;
}

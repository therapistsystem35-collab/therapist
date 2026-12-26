<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * Who set an appointment's status.
 *
 * - Therapist: an explicit status action (complete, cancel, missed, …) or a
 *   therapist-created booking.
 * - System: automatic — the end-time auto-close job or the past/future
 *   re-derivation after a date/time edit.
 * - Import: reserved for bulk imports (status events only).
 * - Patient: the patient cancelled through their private manage link (online booking, spec 13.5.2).
 */
enum AppointmentStatusSource: string
{
    case Therapist = 'therapist';
    case System = 'system';
    case Import = 'import';
    case Patient = 'patient';
}

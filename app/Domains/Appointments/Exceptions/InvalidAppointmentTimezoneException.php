<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Exceptions;

use RuntimeException;

/**
 * Reported (never thrown to the caller) when a stored zone identifier is not
 * usable and AppointmentClock falls back to another zone.
 */
class InvalidAppointmentTimezoneException extends RuntimeException {}

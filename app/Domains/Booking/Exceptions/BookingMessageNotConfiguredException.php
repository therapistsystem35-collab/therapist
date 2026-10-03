<?php

declare(strict_types=1);

namespace App\Domains\Booking\Exceptions;

use RuntimeException;

/**
 * A booking WhatsApp template SID is not set. The message job fails, which lands in failed_jobs and
 * tells the therapist to call the patient (edge 29), instead of sending nothing silently.
 */
final class BookingMessageNotConfiguredException extends RuntimeException {}

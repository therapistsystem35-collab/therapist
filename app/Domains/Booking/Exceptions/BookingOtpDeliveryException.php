<?php

declare(strict_types=1);

namespace App\Domains\Booking\Exceptions;

use RuntimeException;

/**
 * Final OTP delivery failure. Its message has the code removed.
 */
final class BookingOtpDeliveryException extends RuntimeException {}

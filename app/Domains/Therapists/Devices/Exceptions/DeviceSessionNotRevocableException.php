<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Exceptions;

use RuntimeException;

final class DeviceSessionNotRevocableException extends RuntimeException
{
    public static function currentDevice(): self
    {
        return new self('You cannot log out of your current device from this list.');
    }

    public static function alreadyLoggedOut(): self
    {
        return new self('This device is already logged out.');
    }

    public static function notOwnedByUser(): self
    {
        return new self('Device not found.');
    }
}

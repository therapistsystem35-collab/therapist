<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class EncryptedId
{
    public static function encode(int $id): string
    {
        return Crypt::encryptString((string) $id);
    }

    public static function decode(string $encrypted): int
    {
        try {
            $value = Crypt::decryptString($encrypted);

            if (! ctype_digit($value) || (int) $value <= 0) {
                abort(404);
            }

            return (int) $value;

        } catch (DecryptException) {
            abort(404);
        }
    }
}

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

    /** 404 for anything that is not an id this app encoded. */
    public static function decode(string $encrypted): int
    {
        return self::tryDecode($encrypted) ?? abort(404);
    }

    /** `null` for anything that is not an id this app encoded, for callers that answer with a form error or a default. */
    public static function tryDecode(string $encrypted): ?int
    {
        try {
            $value = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}

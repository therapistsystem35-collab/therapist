<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A category id from the client (EncryptedId). Unlike EncryptedId::decode a bad value is a form error, not a 404.
 */
final class ExpenseCategoryId
{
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

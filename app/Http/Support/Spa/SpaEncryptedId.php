<?php

declare(strict_types=1);

namespace App\Http\Support\Spa;

use App\Core\Support\EncryptedId;

final class SpaEncryptedId
{
    public static function decodeOrAbort(string $encrypted): int
    {
        return EncryptedId::decode($encrypted);
    }
}

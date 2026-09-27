<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Patients\Support\PhoneE164Normalizer;

final class UserPhoneNormalized
{
    /**
     * Canonical comparable key for SQL lookups (see PhoneE164Normalizer::comparable()).
     */
    public static function fromRawPhone(?string $phone): ?string
    {
        $comparable = app(PhoneE164Normalizer::class)->comparable($phone);

        if ($comparable === '') {
            return null;
        }

        return $comparable;
    }
}

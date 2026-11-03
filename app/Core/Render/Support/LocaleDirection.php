<?php

declare(strict_types=1);

namespace App\Core\Render\Support;

final class LocaleDirection
{
    public static function for(string $locale): string
    {
        return $locale === 'ar' ? 'rtl' : 'ltr';
    }
}

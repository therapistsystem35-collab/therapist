<?php

declare(strict_types=1);

namespace App\Core\Render\Support;

use App\Support\Localization\PublicLocale;

final class LocaleDirection
{
    public static function for(string $locale): string
    {
        return PublicLocale::direction($locale);
    }
}

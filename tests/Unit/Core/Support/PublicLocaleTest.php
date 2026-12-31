<?php

declare(strict_types=1);

use App\Support\Localization\PublicLocale;

it('leaves French out while the French flag is off', function (): void {
    config(['locales.french_enabled' => false]);

    expect(PublicLocale::supported())->toBe(['en', 'ar'])
        ->and(PublicLocale::routePattern())->toBe('en|ar|fr')
        ->and(PublicLocale::isSupported('fr'))->toBeFalse()
        ->and(PublicLocale::normalize('fr'))->toBe('en')
        ->and(PublicLocale::normalize('fr-FR'))->toBe('en');
});

it('offers French once the flag is on', function (): void {
    config(['locales.french_enabled' => true]);

    expect(PublicLocale::supported())->toBe(['en', 'ar', 'fr'])
        ->and(PublicLocale::routePattern())->toBe('en|ar|fr')
        ->and(PublicLocale::normalize('fr'))->toBe('fr')
        ->and(PublicLocale::normalize('fr_FR'))->toBe('fr');
});

it('normalizes unknown, empty and region-tagged locales', function (): void {
    expect(PublicLocale::normalize(null))->toBe('en')
        ->and(PublicLocale::normalize(''))->toBe('en')
        ->and(PublicLocale::normalize('de'))->toBe('en')
        ->and(PublicLocale::normalize('ar'))->toBe('ar')
        ->and(PublicLocale::normalize('ar_LB'))->toBe('ar')
        ->and(PublicLocale::normalize('arabic'))->toBe('en');
});

it('reads only Arabic right to left', function (): void {
    expect(PublicLocale::direction('ar'))->toBe('rtl')
        ->and(PublicLocale::direction('en'))->toBe('ltr')
        ->and(PublicLocale::direction('fr'))->toBe('ltr')
        ->and(PublicLocale::isRtl('fr'))->toBeFalse();
});

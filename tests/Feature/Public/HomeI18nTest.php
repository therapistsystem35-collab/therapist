<?php

declare(strict_types=1);

use App\Support\Localization\ArabicNumeralConverter;
use App\Support\Localization\PublicTranslator;

it('converts western digits to eastern arabic-indic digits', function (): void {
    expect(ArabicNumeralConverter::convert('2026'))->toBe('٢٠٢٦')
        ->and(ArabicNumeralConverter::convert('0'))->toBe('٠')
        ->and(ArabicNumeralConverter::convert('abc123def'))->toBe('abc١٢٣def');
});

it('localizes numeric translation placeholders for arabic public strings', function (): void {
    $message = PublicTranslator::trans('marketing.waitlist.validation_full_name_max', ['max' => 120], 'ar');

    expect($message)->toContain('١٢٠')
        ->and($message)->not->toContain('120');
});

it('renders real arabic copy on the arabic public home route', function (): void {
    $this->get('/ar/home')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('الرئيسية', false);
});

it('serves localized public home routes with correct text direction', function (string $locale, string $direction): void {
    $this->get("/{$locale}/home")
        ->assertOk()
        ->assertSee('dir="'.$direction.'"', false);
})->with([
    ['en', 'ltr'],
    ['ar', 'rtl'],
]);

it('redirects bare root and legacy home paths to the english home route', function (string $uri): void {
    $this->get($uri)
        ->assertRedirect('/en/home')
        ->assertStatus(302);
})->with([
    '/',
    '/home',
]);

it('keeps english and arabic public translation keys in parity for home sections', function (): void {
    $sections = ['nav', 'seo', 'hero', 'features', 'waitlist', 'footer'];

    foreach ($sections as $section) {
        $file = in_array($section, ['nav', 'seo', 'footer'], true) ? 'site' : 'marketing';
        $englishKeys = array_keys((require lang_path("en/{$file}.php"))[$section]);
        $arabicKeys = array_keys((require lang_path("ar/{$file}.php"))[$section]);

        sort($englishKeys);
        sort($arabicKeys);

        expect($arabicKeys)->toBe($englishKeys);
    }
});

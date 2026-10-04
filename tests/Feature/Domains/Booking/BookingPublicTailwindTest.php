<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingRequest;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * Review decision 5: the public booking and manage pages are Tailwind, on the public site's fonts and
 * palette. The plain stylesheet is gone. Tests run with Vite faked, so no build is needed.
 */
it('loads one Tailwind entry through Vite and no plain booking stylesheet', function (): void {
    $layout = (string) file_get_contents(resource_path('views/booking/layout.blade.php'));

    expect($layout)->toContain("@vite(['resources/css/booking-public.css', 'resources/js/booking-public.js'])")
        ->and($layout)->not->toContain('css/booking/booking.css')
        ->and($layout)->toContain("@include('partials.favicon')")
        ->and(file_exists(public_path('css/booking/booking.css')))->toBeFalse()
        ->and((string) file_get_contents(base_path('vite.config.js')))->toContain("'resources/css/booking-public.css'")->toContain("'resources/js/booking-public.js'");
});

it('keeps the public site fonts and palette in the Tailwind entry', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));
    $site = (string) file_get_contents(public_path('css/filament/public/home.css'));

    expect($css)->toContain("@source '../views/booking'")
        ->and($css)->toContain("'Manrope'")->toContain("'IBM Plex Sans Arabic'")
        ->and(strtolower($css))->toContain('#207fbf')->toContain('#4caf93')->toContain('#ebf5ee');

    // The same font files the public site loads.
    foreach (['fonts/manrope/manrope-latin-wght-normal.woff2', 'fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2'] as $font) {
        expect($css)->toContain($font)->and($site)->toContain($font)->and(file_exists(public_path($font)))->toBeTrue();
    }
});

it('has no leftover plain css classes or inline styles in any booking view', function (): void {
    foreach (glob(resource_path('views/booking/{,partials/}*.blade.php'), GLOB_BRACE) as $file) {
        $source = (string) file_get_contents($file);

        expect([basename($file) => preg_match('/\bbk-[a-z]/', $source) === 1])->toBe([basename($file) => false])
            ->and([basename($file) => str_contains($source, '<style')])->toBe([basename($file) => false])
            ->and([basename($file) => str_contains($source, ' style=')])->toBe([basename($file) => false]);
    }
});

it('renders the booking pages with Tailwind utilities, the language switch and the public site fonts preloaded', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")->assertOk()
        ->assertSee('tlb-card', false)->assertSee('max-w-[960px]', false)->assertSee('tlb-choice', false)
        ->assertSee('fonts/manrope/manrope-latin-wght-normal.woff2', false)
        ->assertSee('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2', false)
        ->assertSee('?lang=ar', false);
});

it('renders the manage page and the unknown link page with the same layout', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);

    $this->get('/booking/'.$created->plainToken)->assertOk()->assertSee('tlb-card', false)->assertSee('data-booking-footer', false);
    $this->get('/booking/'.str_repeat('z', 48))->assertNotFound()->assertSee('tlb-card', false);
    expect(BookingRequest::query()->count())->toBe(1);
});

it('uses the fake Vite in booking tests, so no build output is needed', function (): void {
    expect(get_class(app(Illuminate\Foundation\Vite::class)))->not->toBe(Illuminate\Foundation\Vite::class);

    $this->get('/book/'.publicFlowSetUp()[2])->assertOk()->assertDontSee('/build/assets', false);
});

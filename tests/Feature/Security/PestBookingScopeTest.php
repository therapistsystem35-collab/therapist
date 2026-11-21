<?php

declare(strict_types=1);

use Illuminate\Foundation\Vite;

/**
 * The booking-only hook in tests/Pest.php (Vite faked) is scoped to
 * tests/Feature/Domains/Booking. This test lives outside it and proves nothing leaks out.
 */
it('leaves Vite alone outside the booking tests', function (): void {
    expect(get_class(app(Vite::class)))->toBe(Vite::class);
});

it('scopes the booking hook by directory in Pest.php', function (): void {
    $pest = (string) file_get_contents(base_path('tests/Pest.php'));

    expect($pest)->toContain("})->in('Feature/Domains/Booking');");
});

<?php

declare(strict_types=1);

use Illuminate\Foundation\Vite;

/**
 * The booking-only hook in tests/Pest.php (message channel log, Vite faked) is scoped to
 * tests/Feature/Domains/Booking. This test lives outside it and proves nothing leaks out.
 */
it('leaves the message channel and Vite alone outside the booking tests', function (): void {
    expect(config('services.message_channel'))->toBe(env('MESSAGE_CHANNEL', 'whatsapp'))
        ->and(get_class(app(Vite::class)))->toBe(Vite::class);
});

it('scopes the booking hook and the concurrency suite by directory in Pest.php, and keeps the default phpunit.xml free of the concurrency suite', function (): void {
    $pest = (string) file_get_contents(base_path('tests/Pest.php'));
    $default = (string) file_get_contents(base_path('phpunit.xml'));

    expect($pest)->toContain("})->in('Feature/Domains/Booking');")
        ->and($default)->not->toContain('Concurrency')
        ->and((string) file_get_contents(base_path('phpunit.concurrency.xml')))->toContain('tests/Concurrency');
});

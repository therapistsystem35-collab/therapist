<?php

declare(strict_types=1);

use App\Domains\Booking\Support\BookingPatientDate;
use Carbon\CarbonImmutable;

it('writes Arabic booking dates with Levantine month names, never the Gulf ones', function (): void {
    $date = CarbonImmutable::parse('2026-11-18');

    expect(BookingPatientDate::monthYear($date, 'ar'))->toBe('تشرين الثاني 2026')
        ->and(BookingPatientDate::dayWithYear($date, 'ar'))->toContain('18 تشرين الثاني 2026')
        ->and(BookingPatientDate::day($date, 'ar'))->not->toContain('نوفمبر')
        ->and(BookingPatientDate::time('12:30', 'ar'))->toBe('12:30 مساءً');
});

it('keeps English booking dates as they were', function (): void {
    $date = CarbonImmutable::parse('2026-11-18');

    expect(BookingPatientDate::monthYear($date, 'en'))->toBe('November 2026')
        ->and(BookingPatientDate::dayWithYear($date, 'en'))->toBe('Wednesday 18 November 2026')
        ->and(BookingPatientDate::time('12:30', 'en'))->toBe('12:30 PM');
});

it('writes French booking dates with French names and a 24-hour clock', function (): void {
    config(['locales.french_enabled' => true]);
    $date = CarbonImmutable::parse('2026-11-18 14:05');

    expect(BookingPatientDate::monthYear($date, 'fr'))->toBe('novembre 2026')
        ->and(BookingPatientDate::day($date, 'fr'))->toBe('mercredi 18 novembre')
        ->and(BookingPatientDate::dayWithYear($date, 'fr'))->toBe('mercredi 18 novembre 2026')
        ->and(BookingPatientDate::shortDay($date, 'fr'))->toBe('mer. 18 nov.')
        ->and(BookingPatientDate::sheetDay($date, 'fr'))->toBe('mer. 18 nov.')
        ->and(BookingPatientDate::messageDay($date, 'fr'))->toBe('mer. 18 nov.')
        ->and(BookingPatientDate::time('12:30', 'fr'))->toBe('12:30')
        ->and(BookingPatientDate::clock($date, 'fr'))->toBe('14:05');
});

it('keeps the sheet and message labels as they were in English and Arabic', function (): void {
    $date = CarbonImmutable::parse('2026-11-18 14:05');

    expect(BookingPatientDate::sheetDay($date, 'en'))->toBe('Wed, Nov 18')
        ->and(BookingPatientDate::messageDay($date, 'en'))->toBe('Wed, Nov 18')
        ->and(BookingPatientDate::clock($date, 'en'))->toBe('2:05 PM')
        ->and(BookingPatientDate::sheetDay($date, 'ar'))->toBe(BookingPatientDate::day($date, 'ar'))
        ->and(BookingPatientDate::clock($date, 'ar'))->toBe('2:05 مساءً');
});

it('reads French as English while the French flag is off', function (): void {
    config(['locales.french_enabled' => false]);
    $date = CarbonImmutable::parse('2026-11-18');

    expect(BookingPatientDate::day($date, 'fr'))->toBe('Wednesday 18 November');
});

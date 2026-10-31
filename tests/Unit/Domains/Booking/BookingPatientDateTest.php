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

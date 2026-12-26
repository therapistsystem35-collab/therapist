<?php

declare(strict_types=1);

use App\Core\Support\PhysioUiPrefs;
use Illuminate\Support\Facades\Cookie;

it('reads a valid calendar view cookie and ignores invalid values', function (): void {
    request()->cookies->set(PhysioUiPrefs::COOKIE_CALENDAR_VIEW, 'week');
    expect(PhysioUiPrefs::calendarView())->toBe('week');

    request()->cookies->set(PhysioUiPrefs::COOKIE_CALENDAR_VIEW, 'nope');
    expect(PhysioUiPrefs::calendarView())->toBe('week');
    expect(PhysioUiPrefs::calendarView('day'))->toBe('day');
});

it('queues calendar view and shared period cookies when remembering', function (): void {
    PhysioUiPrefs::rememberCalendarView('month');
    PhysioUiPrefs::rememberDefaultPeriod('yearly');
    PhysioUiPrefs::rememberCalendarView('invalid');
    PhysioUiPrefs::rememberDefaultPeriod('invalid');

    $queued = Cookie::getQueuedCookies();
    $byName = [];
    foreach ($queued as $cookie) {
        $byName[$cookie->getName()] = $cookie->getValue();
    }

    expect($byName[PhysioUiPrefs::COOKIE_CALENDAR_VIEW] ?? null)->toBe('month')
        ->and($byName[PhysioUiPrefs::COOKIE_DEFAULT_PERIOD] ?? null)->toBe('yearly');
});

it('reads a valid shared period cookie for analysis and finance', function (): void {
    request()->cookies->set(PhysioUiPrefs::COOKIE_DEFAULT_PERIOD, 'weekly');
    expect(PhysioUiPrefs::defaultPeriod())->toBe('weekly');

    request()->cookies->set(PhysioUiPrefs::COOKIE_DEFAULT_PERIOD, 'nope');
    expect(PhysioUiPrefs::defaultPeriod('monthly'))->toBe('monthly');
});

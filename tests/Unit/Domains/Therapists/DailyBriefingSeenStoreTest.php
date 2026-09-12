<?php

declare(strict_types=1);

use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::store('array')->flush();
});

it('marks the therapist as having seen the briefing for today', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $store = new DailyBriefingSeenStore('array');

    expect($store->hasSeenToday(42))->toBeFalse();

    $store->markSeenToday(42);

    expect($store->hasSeenToday(42))->toBeTrue();

    Carbon::setTestNow();
});

it('treats a new calendar day as unseen', function (): void {
    Carbon::setTestNow('2026-09-12 23:30:00');

    $store = new DailyBriefingSeenStore('array');
    $store->markSeenToday(7);

    expect($store->hasSeenToday(7))->toBeTrue();

    Carbon::setTestNow('2026-09-13 00:01:00');

    expect($store->hasSeenToday(7))->toBeFalse();

    Carbon::setTestNow();
});

it('ignores non-positive user ids', function (): void {
    $store = new DailyBriefingSeenStore('array');

    $store->markSeenToday(0);

    expect($store->hasSeenToday(0))->toBeFalse();
});

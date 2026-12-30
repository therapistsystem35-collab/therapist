<?php

declare(strict_types=1);

use App\Core\Support\RealtimeBroadcast;
use App\Domains\Appointments\Events\TherapistCalendarUpdated;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Notifications\Events\NotificationInboxUpdated;
use App\Domains\Notifications\Support\NotificationInboxRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

// A refused or hung Reverb throws out of event() for a ShouldBroadcastNow event; a throwing listener stands in for it.
function failRealtime(string $event): void
{
    Event::listen($event, static function (): never {
        throw new RuntimeException('Reverb refused the connection');
    });
}

it('swallows a failed broadcast and logs one warning a minute', function (): void {
    failRealtime(TherapistCalendarUpdated::class);
    Log::spy();

    RealtimeBroadcast::fire(new TherapistCalendarUpdated(7));
    RealtimeBroadcast::fire(new TherapistCalendarUpdated(7));

    Log::shouldHaveReceived('warning')->once();
});

it('fires the event when the broadcast works', function (): void {
    $seen = [];
    Event::listen(TherapistCalendarUpdated::class, static function (TherapistCalendarUpdated $event) use (&$seen): void {
        $seen[] = $event;
    });

    RealtimeBroadcast::fire(new TherapistCalendarUpdated(7));

    expect($seen)->toHaveCount(1);
});

it('does not fail a committed calendar write when Reverb is down', function (): void {
    failRealtime(TherapistCalendarUpdated::class);

    $result = DB::transaction(static function (): string {
        CalendarRealtime::bump(7);

        return 'saved';
    });

    expect($result)->toBe('saved');
});

it('does not fail a notification write when Reverb is down', function (): void {
    failRealtime(NotificationInboxUpdated::class);
    $therapist = makeTherapistProfile();

    app(NotificationInboxRealtime::class)->publishCountForUser((int) $therapist->user_id);

    expect(true)->toBeTrue();
});

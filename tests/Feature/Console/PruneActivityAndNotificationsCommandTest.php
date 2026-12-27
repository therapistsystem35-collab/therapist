<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| theralink:prune-activity-and-notifications: inbox and hourly activity retention.
| Read notifications go after 6 months, any notification after 12, "export ready" a week after its link
| expired; hourly activity after 13 months. Audit logs and daily activity are never touched.
|--------------------------------------------------------------------------
*/

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-26 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/** @param array<string, mixed> $overrides */
function pruneNotification(User $user, string $title, Carbon $createdAt, bool $read, array $overrides = []): void
{
    DB::table('notifications')->insert(array_merge([
        'user_id' => $user->id,
        'from_user_id' => $user->id,
        'to_user_id' => $user->id,
        'title' => $title,
        'message' => $title,
        'type' => 'general',
        'status' => $read ? 'read' : 'unread',
        'read_at' => $read ? $createdAt : null,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ], $overrides));
}

/** @return list<string> */
function pruneRemainingTitles(): array
{
    return DB::table('notifications')->orderBy('title')->pluck('title')->all();
}

it('deletes read notifications after 6 months and every notification after 12', function (): void {
    $user = User::factory()->create();
    $now = Carbon::now();

    pruneNotification($user, 'read-5-months', $now->copy()->subMonths(5), read: true);
    pruneNotification($user, 'read-7-months', $now->copy()->subMonths(7), read: true);
    pruneNotification($user, 'unread-7-months', $now->copy()->subMonths(7), read: false);
    pruneNotification($user, 'unread-13-months', $now->copy()->subMonths(13), read: false);
    pruneNotification($user, 'read-13-months', $now->copy()->subMonths(13), read: true);
    // Half read (read_at set but status still unread) counts as unread, as in the unread badge.
    pruneNotification($user, 'half-read-7-months', $now->copy()->subMonths(7), read: true, overrides: ['status' => 'unread']);

    $this->artisan('theralink:prune-activity-and-notifications')->assertSuccessful();

    expect(pruneRemainingTitles())->toBe(['half-read-7-months', 'read-5-months', 'unread-7-months']);
});

it('deletes export-ready notifications a week after their link expired, and keeps live or unreadable ones', function (): void {
    $user = User::factory()->create();
    $now = Carbon::now();
    $export = fn (string $title, ?string $expiresAt) => pruneNotification($user, $title, $now->copy()->subDays(10), read: false, overrides: [
        'type' => 'export_ready',
        'metadata' => json_encode(array_filter([
            'action_url' => 'https://example.test/download',
            'action_expires_at' => $expiresAt,
        ], fn ($value) => $value !== null)),
    ]);

    $export('expired-8-days-ago', $now->copy()->subDays(8)->toIso8601String());
    $export('expired-2-days-ago', $now->copy()->subDays(2)->toIso8601String());
    $export('still-valid', $now->copy()->addDay()->toIso8601String());
    $export('no-expiry', null);
    $export('bad-expiry', 'not a date');
    // A general notification with the same metadata shape is not an export.
    pruneNotification($user, 'general-with-expiry', $now->copy()->subDays(10), read: false, overrides: [
        'metadata' => json_encode(['action_expires_at' => $now->copy()->subDays(30)->toIso8601String()]),
    ]);

    $this->artisan('theralink:prune-activity-and-notifications')->assertSuccessful();

    expect(pruneRemainingTitles())->toBe(['bad-expiry', 'expired-2-days-ago', 'general-with-expiry', 'no-expiry', 'still-valid']);
});

it('keeps 13 months of hourly activity, and leaves daily activity and audit logs alone', function (): void {
    $user = User::factory()->create();
    $now = Carbon::now();

    foreach (['2025-11-25', '2025-11-26', '2026-06-01'] as $date) {
        DB::table('user_activity_hours')->insert(['user_id' => $user->id, 'activity_date' => $date, 'hour' => 9, 'hits' => 3]);
    }

    $dailyBefore = DB::table('user_daily_activity')->count();
    $auditBefore = DB::table('audit_logs')->count();

    $this->artisan('theralink:prune-activity-and-notifications')->assertSuccessful();

    // Cutoff is 13 months before 2026-12-26: 2025-11-26 is kept, the day before goes.
    expect(DB::table('user_activity_hours')->orderBy('activity_date')->pluck('activity_date')->map(fn ($d) => substr((string) $d, 0, 10))->all())
        ->toBe(['2025-11-26', '2026-06-01'])
        ->and(DB::table('user_daily_activity')->count())->toBe($dailyBefore)
        ->and(DB::table('audit_logs')->count())->toBe($auditBefore);
});

it('deletes in batches past the batch size', function (): void {
    $user = User::factory()->create();
    $old = Carbon::now()->subMonths(13);
    $rows = [];

    for ($i = 0; $i < 2500; $i++) {
        $rows[] = [
            'user_id' => $user->id, 'from_user_id' => $user->id, 'to_user_id' => $user->id,
            'title' => "old-{$i}", 'message' => 'x', 'type' => 'general', 'status' => 'unread',
            'created_at' => $old, 'updated_at' => $old,
        ];
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('notifications')->insert($chunk);
    }

    pruneNotification($user, 'recent', Carbon::now()->subDay(), read: false);

    $this->artisan('theralink:prune-activity-and-notifications')->assertSuccessful();

    expect(pruneRemainingTitles())->toBe(['recent']);
});

it('is scheduled daily after the backup', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'theralink:prune-activity-and-notifications'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('50 3 * * *');
});

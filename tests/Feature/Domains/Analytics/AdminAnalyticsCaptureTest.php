<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Actions\RecordUserDailyActivityAction;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserDailyActivityRepository;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\SubscriptionExpiryService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../Support/admin-analytics-fixtures.php';

afterEach(fn () => Carbon::setTestNow());

it('records therapist activity at most once per Beirut day', function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 23:50:00');
    [$therapist] = aaTherapist();
    $patient = User::factory()->patient()->create();
    $action = app(RecordUserDailyActivityAction::class);

    $action->execute($therapist);
    $action->execute($therapist);
    $action->execute($patient);

    $rows = DB::table('user_daily_activity')->get();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->user_id)->toBe($therapist->id)
        ->and((string) $rows[0]->activity_date)->toStartWith('2026-10-12')
        ->and((int) $rows[0]->hits)->toBe(1);

    aaFreezeNow('2026-10-13 00:05:00');
    $action->execute($therapist);

    expect(DB::table('user_daily_activity')->count())->toBe(2);
});

it('never lets a daily activity write failure break the request', function (): void {
    Cache::flush();
    app()->instance(IUserDailyActivityRepository::class, new class implements IUserDailyActivityRepository
    {
        public function record(int $userId, string $activityDate, CarbonImmutable $seenAt): void
        {
            throw new RuntimeException('activity table is down');
        }
    });
    [$therapist] = aaTherapist();

    app(RecordUserDailyActivityAction::class)->execute($therapist);

    expect(true)->toBeTrue();
});

it('links a lead to a therapist created with the same normalized phone and never overwrites a link', function (): void {
    $other = User::factory()->therapist()->create();
    DB::table('therapist_leads')->insert([
        ['name' => 'Match', 'phone' => '+961 70 123 456', 'phone_digits' => '96170123456', 'status' => 'not_contacted', 'source' => 'inbound', 'converted_user_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Linked', 'phone' => '+961 71 000 000', 'phone_digits' => '96171000000', 'status' => 'not_contacted', 'source' => 'event', 'converted_user_id' => $other->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    [$new] = aaTherapist(['user' => ['phone' => '+96170123456', 'phone_normalized' => '70123456']]);
    TherapistAccountCreated::dispatch($new);

    expect(DB::table('therapist_leads')->where('name', 'Match')->value('converted_user_id'))->toBe($new->id);

    [$again] = aaTherapist(['user' => ['phone' => '+96171000000', 'phone_normalized' => '71000000']]);
    TherapistAccountCreated::dispatch($again);

    expect(DB::table('therapist_leads')->where('name', 'Linked')->value('converted_user_id'))->toBe($other->id);
});

it('backfills lead links by phone and supports a dry run', function (): void {
    [$therapist] = aaTherapist(['user' => ['phone' => '+96170999888', 'phone_normalized' => '70999888']]);
    DB::table('therapist_leads')->insert([
        'name' => 'Old lead', 'phone' => '+96170999888', 'phone_digits' => '96170999888', 'status' => 'subscribed', 'source' => 'referral',
        'converted_user_id' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('theralink:backfill-therapist-lead-links', ['--dry-run' => true])->expectsOutputToContain('1 lead(s) would be linked.')->assertSuccessful();
    expect(DB::table('therapist_leads')->value('converted_user_id'))->toBeNull();

    $this->artisan('theralink:backfill-therapist-lead-links')->expectsOutputToContain('1 lead(s) linked.')->assertSuccessful();
    expect(DB::table('therapist_leads')->value('converted_user_id'))->toBe($therapist->id);
});

it('flags only subscriptions written as grace days', function (): void {
    [$user, $profile] = aaTherapist(['ends' => now()->addDay()]);

    app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        days: 3,
        notes: SubscriptionExpiryService::GRACE_NOTES,
        isGrace: true,
    ));

    $grace = Subscription::query()->where('therapist_id', $user->id)->latest('id')->firstOrFail();

    expect($grace->is_grace)->toBeTrue()
        ->and($grace->notes)->toBe(SubscriptionExpiryService::GRACE_NOTES);

    $plain = Subscription::factory()->create(['therapist_id' => $user->id]);

    expect($plain->fresh()->is_grace)->toBeFalse();
});

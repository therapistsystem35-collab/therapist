<?php

declare(strict_types=1);

use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Domains\Analytics\Admin\Actions\RecordUserActivityHourAction;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

beforeEach(function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function aaName(User $user): string
{
    return trim($user->first_name.' '.$user->last_name);
}

// --- Paying vs revenue -------------------------------------------------------

it('keeps demo payments out of paying, revenue, refunds and the average alike', function (): void {
    aaTherapist(['payment' => 'demo', 'paid_at' => now()->subDays(2)]);
    [$real] = aaTherapist(['payment' => 'real', 'paid_at' => now()->subDays(2)]);

    $primary = collect(aaSection('kpi_primary')['cards'])->keyBy('key');
    $strip = aaSection('kpi_secondary')['revenue'];

    expect($primary['paying']['value'])->toBe(1)
        ->and($strip)->toHaveCount(1)
        ->and($strip[0]['amount'])->toBe(50.0)
        ->and($strip[0]['payers'])->toBe(1)
        ->and($strip[0]['average'])->toBe(50.0);
});

it('shows no revenue and no paying therapists when every payment is a demo payment', function (): void {
    aaTherapist(['payment' => 'demo', 'paid_at' => now()->subDays(2)]);
    $subscription = DB::table('subscriptions')->first();
    DB::table('payments')->insert([
        'subscription_id' => $subscription->id, 'payment_provider' => 'demo', 'status' => 'refunded', 'currency' => 'USD',
        'amount' => 20, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $primary = collect(aaSection('kpi_primary')['cards'])->keyBy('key');

    expect($primary['paying']['value'])->toBe(0)
        ->and(aaSection('kpi_secondary')['revenue'])->toBe([]);
});

it('reports a null average when a currency has refunds but no paying therapist', function (): void {
    [, , $subscription] = aaTherapist(['payment' => 'real', 'paid_at' => now()->subDays(60)]);
    DB::table('payments')->insert([
        'subscription_id' => $subscription->id, 'payment_provider' => 'whish', 'status' => 'refunded', 'currency' => 'USD',
        'amount' => 20, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $strip = aaSection('kpi_secondary')['revenue'];

    expect($strip)->toHaveCount(1)
        ->and($strip[0]['amount'])->toBe(0.0)
        ->and($strip[0]['refunded'])->toBe(20.0)
        ->and($strip[0]['average'])->toBeNull();
});

// --- Subscription donut ---------------------------------------------------------

it('makes the donut slices add up exactly to the subscribed total and reports cancelled separately', function (): void {
    aaTherapist(['payment' => 'real']);                            // paying
    aaTherapist();                                                 // complimentary
    aaTherapist(['plan' => aaPlan(true)]);                         // trial
    aaTherapist(['ends' => now()->addDays(10)]);                   // expiring
    aaTherapist(['grace' => true]);                                // auto grace (still subscribed)
    aaTherapist(['ends' => now()->subDay()]);                      // post-expiry grace: not subscribed
    aaTherapist(['status' => 'cancelled']);                        // cancelled with time left: still subscribed

    $status = aaSection('growth')['status'];
    $keys = array_column($status['slices'], 'key');

    expect($keys)->not->toContain('cancelled')
        ->and(array_sum(array_column($status['slices'], 'value')))->toBe($status['total'])
        ->and($status['total'])->toBe(6)
        ->and(array_sum(array_column($status['slices'], 'percent')))->toEqualWithDelta(100.0, 0.2)
        ->and($status)->toHaveKey('cancelled');
});

// --- Funnel ---------------------------------------------------------------------

it('starts the funnel at Signed up with a note when there are no leads in the period', function (): void {
    aaTherapist(['created_at' => now()->subDays(5)]);
    aaTherapist(['created_at' => now()->subDays(6)]);

    $funnel = aaSection('engagement')['funnel'];

    expect(array_column($funnel['steps'], 'key'))->toBe(['signed_up', 'activated', 'paying'])
        ->and($funnel['note'])->toBe('No linked leads in this period')
        ->and($funnel['steps'][0]['conversion'])->toBeNull()
        ->and($funnel['steps'][1]['of_first'])->toBe(0.0);
});

it('keeps the Leads step and relates each step to the first and to the previous one', function (): void {
    [$a] = aaTherapist(['payment' => 'real', 'user' => ['account_claimed_at' => now()->subDay()], 'created_at' => now()->subDays(10)]);
    aaPatient($a);
    aaAppointment($a, '2026-10-09');
    aaTherapist(['created_at' => now()->subDays(8)]);
    foreach (['A', 'B', 'C', 'D'] as $i => $name) {
        DB::table('therapist_leads')->insert(['name' => $name, 'phone' => '+9617000000'.$i, 'phone_digits' => '9617000000'.$i, 'status' => 'not_contacted', 'source' => 'inbound', 'created_at' => now()->subDays(3), 'updated_at' => now()]);
    }

    $funnel = aaSection('engagement')['funnel'];
    $steps = collect($funnel['steps'])->keyBy('key');

    expect($funnel['note'])->toBeNull()
        ->and(array_keys($steps->all()))->toBe(['leads', 'signed_up', 'activated', 'paying'])
        ->and($steps['signed_up']['conversion'])->toBe(50.0)
        ->and($steps['activated']['conversion'])->toBe(50.0)
        ->and($steps['activated']['of_first'])->toBe(25.0);
});

// --- Needs attention ----------------------------------------------------------------

it('names the first missing activation step in the attention list', function (): void {
    // Never logged in: no claim stamp and never seen.
    [$unclaimed] = aaTherapist(['created_at' => now()->subDays(30), 'user' => ['last_seen_at' => null, 'account_claimed_at' => null]]);
    [$noPatient] = aaTherapist(['created_at' => now()->subDays(30), 'user' => ['last_seen_at' => now(), 'account_claimed_at' => now()->subDays(20)]]);
    [$noAppointment] = aaTherapist(['created_at' => now()->subDays(30), 'user' => ['last_seen_at' => now(), 'account_claimed_at' => now()->subDays(20)]]);
    aaPatient($noAppointment);
    [$young] = aaTherapist(['created_at' => now()->subDays(2), 'user' => ['last_seen_at' => now()]]);

    $rows = collect(aaSection('attention')['rows'])->keyBy('name');

    expect($rows[aaName($unclaimed)]['reason_label'])->toBe('Account not claimed')
        ->and($rows[aaName($noPatient)]['reason_label'])->toBe('No patient yet')
        ->and($rows[aaName($noAppointment)]['reason_label'])->toBe('No appointment yet')
        ->and($rows->has(aaName($young)))->toBeFalse();
});

// --- KPI change badge --------------------------------------------------------------------

it('labels a zero to zero change as No change without a percent', function (): void {
    expect(AnalyticsBuckets::change(0, 0))->toMatchArray(['direction' => 'flat', 'label' => 'No change', 'percent' => null])
        ->and(AnalyticsBuckets::change(7, 7))->toMatchArray(['direction' => 'flat', 'label' => 'No change'])
        ->and(AnalyticsBuckets::change(3, 0)['label'])->toBe('new')
        ->and(AnalyticsBuckets::change(15, 10)['label'])->toBe('+50.0%');
});

it('marks state cards without history so the page shows a trend placeholder', function (): void {
    aaTherapist();
    $cards = collect(aaSection('kpi_primary')['cards'])->keyBy('key');

    expect($cards['subscribed']['kind'])->toBe('state')
        ->and($cards['subscribed']['trend_from'])->toBe('Oct 13')
        ->and($cards['new_patients']['kind'])->toBe('event')
        ->and($cards['new_patients']['trend_from'])->toBeNull();
});

// --- Factory --------------------------------------------------------------------------------

it('does not create an extra therapist profile when PatientFactory gets a therapist id', function (): void {
    [$therapist] = aaTherapist();
    $before = DB::table('therapist_profiles')->count();

    Patient::factory()->create(['therapist_id' => $therapist->id]);

    expect(DB::table('therapist_profiles')->count())->toBe($before);
});

// --- user_activity_hours ------------------------------------------------------------------------

function aaLastSeen(User $user): void
{
    $request = Request::create('/physio');
    $request->setUserResolver(fn () => $user);
    (new RecordUserLastSeen)->handle($request, fn () => response('ok'));
}

it('writes one activity hour per throttled last-seen write', function (): void {
    [$therapist] = aaTherapist();
    $therapist = User::query()->findOrFail($therapist->id);

    aaLastSeen($therapist);
    aaLastSeen($therapist); // inside the 2 minute throttle: no second write

    $rows = DB::table('user_activity_hours')->get();

    expect($rows)->toHaveCount(1)
        ->and((int) $rows[0]->hits)->toBe(1)
        ->and((int) $rows[0]->hour)->toBe(12);

    Carbon::setTestNow(now()->addMinutes(3));
    aaLastSeen(User::query()->findOrFail($therapist->id));

    expect(DB::table('user_activity_hours')->count())->toBe(1)
        ->and((int) DB::table('user_activity_hours')->value('hits'))->toBe(2);
});

it('records the hour and date in the therapist practice time zone', function (): void {
    aaFreezeNow('2026-10-13 02:30:00'); // 19:30 on 12 October in New York
    [$therapist, $profile] = aaTherapist();
    $profile->update(['timezone' => 'America/New_York']);

    aaLastSeen(User::query()->findOrFail($therapist->id));

    $row = DB::table('user_activity_hours')->first();

    expect($row->activity_date)->toBe('2026-10-12')
        ->and((int) $row->hour)->toBe(19);
});

it('falls back to Asia/Beirut when the practice time zone is not valid', function (): void {
    aaFreezeNow('2026-10-13 02:30:00');
    [$therapist, $profile] = aaTherapist();
    DB::table('therapist_profiles')->where('id', $profile->id)->update(['timezone' => 'Not/AZone']);

    aaLastSeen(User::query()->findOrFail($therapist->id));

    $row = DB::table('user_activity_hours')->first();

    expect($row->activity_date)->toBe('2026-10-13')
        ->and((int) $row->hour)->toBe(2);
});

it('records therapists only', function (): void {
    $patient = User::factory()->patient()->create();
    $admin = User::factory()->admin()->create();

    aaLastSeen($patient);
    aaLastSeen($admin);

    expect(DB::table('user_activity_hours')->count())->toBe(0);
});

it('never lets an activity-hour failure break the request', function (): void {
    [$therapist] = aaTherapist();
    $this->app->bind(IUserActivityHoursRepository::class, fn () => new class implements IUserActivityHoursRepository
    {
        public function record(int $userId, string $activityDate, int $hour): void
        {
            throw new RuntimeException('database is down');
        }

        public function deleteBefore(string $beforeDate): int
        {
            return 0;
        }
    });
    $user = User::query()->findOrFail($therapist->id);

    $request = Request::create('/physio');
    $request->setUserResolver(fn () => $user);
    $response = (new RecordUserLastSeen)->handle($request, fn () => response('still served', 200));

    expect($response->getStatusCode())->toBe(200)
        ->and(fn () => app(RecordUserActivityHourAction::class)->execute($user))->not->toThrow(Throwable::class);
});

// --- Usage section ------------------------------------------------------------------------------------

function aaHour(User $user, string $date, int $hour): void
{
    DB::table('user_activity_hours')->insert(['user_id' => $user->id, 'activity_date' => $date, 'hour' => $hour, 'hits' => 3]);
}

it('counts distinct therapists per weekday and hour, summed over dates', function (): void {
    [$a] = aaTherapist();
    [$b] = aaTherapist();
    aaHour($a, '2026-10-06', 10); // Tuesday
    aaHour($b, '2026-10-06', 10);
    aaHour($a, '2026-09-29', 10); // Tuesday a week earlier
    aaHour($a, '2026-10-06', 11);
    aaHour($b, '2026-10-08', 15); // Thursday

    $usage = aaSection('therapist_usage');
    $tuesday = collect($usage['rows'])->firstWhere('day', 'Tuesday');

    expect($tuesday['cells'][10]['value'])->toBe(3)
        ->and($tuesday['cells'][11]['value'])->toBe(1)
        ->and($usage['by_hour'][10])->toBe(3)
        ->and($usage['by_day'][1])->toBe(3)  // Tuesday: (a, 10-06), (b, 10-06), (a, 09-29)
        ->and($usage['by_day'][3])->toBe(1)  // Thursday
        ->and($usage['peak_hour'])->toBe(10)
        ->and($usage['peak_day_index'])->toBe(1)
        ->and($usage['summary'])->toStartWith('Busiest day: Tuesday. Peak hour: 10:00 to 11:00. Average active days per therapist per week:')
        ->and($usage['title'])->toBe('When therapists use TheraLink')
        ->and($usage['empty'])->toBeFalse();
});

it('shows one therapist their own pattern when the filter selects them', function (): void {
    [$a] = aaTherapist();
    [$b] = aaTherapist();
    aaHour($a, '2026-10-06', 10);
    aaHour($b, '2026-10-06', 10);
    aaHour($b, '2026-09-29', 10);

    $usage = aaSection('therapist_usage', filters: ['therapist' => $b->id]);
    $tuesday = collect($usage['rows'])->firstWhere('day', 'Tuesday');

    expect($usage['single'])->toBeTrue()
        ->and($usage['title'])->toBe('When '.aaName($b).' uses TheraLink')
        ->and($tuesday['cells'][10]['value'])->toBe(2);
});

it('reports when tracking started after the period start and an empty state before any data', function (): void {
    expect(aaSection('therapist_usage')['empty'])->toBeTrue();

    [$a] = aaTherapist();
    aaHour($a, '2026-10-06', 9);
    Cache::flush();

    expect(aaSection('therapist_usage')['tracking_started_on'])->toBe('Oct 6, 2026');
});

it('adds active hours to the top therapists and the usage blocks to the export', function (): void {
    [$a] = aaTherapist();
    aaHour($a, '2026-10-06', 9);
    aaHour($a, '2026-10-06', 10);

    $top = aaSection('top')['metrics']['active_hours'];
    $service = app(AdminAnalyticsService::class);
    $titles = array_column($service->exportBlocks($service->buildFilter('30_days')), 'title');

    expect($top['label'])->toBe('Active hours')
        ->and($top['rows'][0]['value'])->toBe(2)
        ->and($titles)->toContain('Therapist activity by hour', 'Therapist activity by weekday');
});

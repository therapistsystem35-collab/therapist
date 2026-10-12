<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use Carbon\Carbon;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

beforeEach(function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function acCache(): AdminAnalyticsSectionCache
{
    return app(AdminAnalyticsSectionCache::class);
}

function acPeriod(string $preset = '30_days', string $from = '', string $to = ''): \App\Core\Analytics\DTO\AnalyticsPeriod
{
    return app(AdminAnalyticsService::class)->buildFilter($preset, $from, $to);
}

/** What the InvokeDeferredCallbacks middleware does once the response is sent. */
function acFinishResponse(): void
{
    app(DeferredCallbackCollection::class)->invoke();
}

// --- Fresh and stale ---------------------------------------------------------------

it('serves a fresh value without running the callback again', function (): void {
    $period = acPeriod();
    $calls = 0;
    $build = function () use (&$calls): string {
        return 'value-'.++$calls;
    };

    expect(acCache()->remember('kpi_primary', $period, $build))->toBe('value-1');

    Carbon::setTestNow(now()->addSeconds(119));

    expect(acCache()->remember('kpi_primary', $period, $build))->toBe('value-1')
        ->and($calls)->toBe(1);
});

it('serves a stale value at once and refreshes it after the response', function (): void {
    $period = acPeriod();
    $calls = 0;
    $build = function () use (&$calls): string {
        return 'value-'.++$calls;
    };

    acCache()->remember('kpi_primary', $period, $build);
    Carbon::setTestNow(now()->addSeconds(121));

    // Stale: the old value comes back and nothing is rebuilt during the request.
    expect(acCache()->remember('kpi_primary', $period, $build))->toBe('value-1')
        ->and($calls)->toBe(1);

    acFinishResponse();

    expect($calls)->toBe(2)
        ->and(acCache()->remember('kpi_primary', $period, $build))->toBe('value-2');
});

it('rebuilds during the request once the stale window has passed', function (): void {
    $period = acPeriod();
    $calls = 0;
    $build = function () use (&$calls): string {
        return 'value-'.++$calls;
    };

    acCache()->remember('attention', $period, $build);
    Carbon::setTestNow(now()->addSeconds(301));

    expect(acCache()->remember('attention', $period, $build))->toBe('value-2');
});

it('reuses a value another request stored while this one waited for the build lock', function (): void {
    $period = acPeriod();
    $key = acCache()->key('growth', $period);

    // Simulates the request that held the lock: it stored the value but not flexible's timestamp yet.
    $lock = Cache::lock($key.':build', 30);
    $lock->get();
    Cache::put($key, 'built-elsewhere', 60);
    $lock->release();

    expect(acCache()->remember('growth', $period, fn (): string => 'built-here'))->toBe('built-elsewhere');
});

it('uses the section times for a current period and day-long times for a past one', function (): void {
    $current = acPeriod();
    $endsToday = acPeriod('custom', '2026-10-01', '2026-10-12');
    $endedYesterday = acPeriod('custom', '2026-09-01', '2026-10-11');

    expect(acCache()->ttl('attention', $current))->toBe([60, 300])
        ->and(acCache()->ttl('revenue', $current))->toBe([120, 600])
        ->and(acCache()->ttl('usage', $current))->toBe([300, 1800])
        ->and(acCache()->ttl('engagement', $current))->toBe([600, 3600])
        ->and(acCache()->ttl('sessions_heatmap', $current))->toBe([900, 7200])
        ->and(acCache()->ttl('distributions', $endsToday))->toBe([900, 7200])
        ->and(acCache()->isPast($endedYesterday))->toBeTrue();

    foreach (AdminAnalyticsService::SECTIONS as $section) {
        expect(acCache()->ttl($section, $endedYesterday))->toBe([86400, 604800]);
    }
});

it('has cache times for every section', function (): void {
    expect(array_keys(AdminAnalyticsSectionCache::TTLS))->toEqualCanonicalizing(AdminAnalyticsService::SECTIONS);
});

it('keeps a past period for a day', function (): void {
    $period = acPeriod('custom', '2026-09-01', '2026-10-11');
    $calls = 0;
    $build = function () use (&$calls): int {
        return ++$calls;
    };

    acCache()->remember('sessions', $period, $build);
    Carbon::setTestNow(now()->addHours(23));
    acCache()->remember('sessions', $period, $build);

    expect($calls)->toBe(1);
});

it('caches the filter option lists', function (): void {
    $service = app(AdminAnalyticsService::class);
    $service->getFilterOptions();

    DB::enableQueryLog();
    $service->getFilterOptions();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(0);
});

// --- Version -----------------------------------------------------------------------

it('bumps the version on therapist create, delete and restore only', function (): void {
    $start = acCache()->version();
    [$therapist] = aaTherapist(['subscribed' => false]);
    $afterCreate = acCache()->version();

    $therapist->forceFill(['last_seen_at' => now(), 'first_name' => 'Renamed'])->save();
    $afterUpdate = acCache()->version();

    $therapist->delete();
    $afterDelete = acCache()->version();

    $therapist->restore();
    $afterRestore = acCache()->version();

    User::factory()->admin()->create();
    User::factory()->patient()->create();
    $afterAdminAndPatient = acCache()->version();

    // The production path: an account without a role in memory, then UserService::assignRole().
    $signup = User::factory()->create();
    app(\App\Domains\Users\Services\UserService::class)->assignRole($signup, \App\Domains\Users\Enums\UserRole::Therapist);
    $afterAssign = acCache()->version();

    expect($afterCreate)->toBe($start + 1)
        ->and($afterUpdate)->toBe($afterCreate)
        ->and($afterDelete)->toBe($afterUpdate + 1)
        ->and($afterRestore)->toBe($afterDelete + 1)
        ->and($afterAdminAndPatient)->toBe($afterRestore)
        ->and($afterAssign)->toBe($afterAdminAndPatient + 1);
});

it('bumps the version when a subscription or plan is created or changed', function (): void {
    [$therapist] = aaTherapist(['subscribed' => false]);

    $version = acCache()->version();
    $plan = aaPlan();
    expect(acCache()->version())->toBe(++$version);

    $plan->update(['price' => 99]);
    expect(acCache()->version())->toBe(++$version);

    $subscription = Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    expect(acCache()->version())->toBe(++$version);

    $subscription->update(['status' => 'cancelled']);
    expect(acCache()->version())->toBe(++$version);
});

it('bumps the version only when a payment is created paid or changes to paid or refunded', function (): void {
    [$therapist] = aaTherapist(['subscribed' => false]);
    $plan = aaPlan();
    $subscription = Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    $version = acCache()->version();

    $pending = Payment::factory()->pending()->create(['subscription_id' => $subscription->id]);
    expect(acCache()->version())->toBe($version);

    $pending->update(['notes' => 'metadata only']);
    expect(acCache()->version())->toBe($version);

    $pending->update(['status' => PaymentStatus::Failed]);
    expect(acCache()->version())->toBe($version);

    $pending->update(['status' => PaymentStatus::Paid]);
    expect(acCache()->version())->toBe(++$version);

    $pending->update(['amount' => 125]);
    expect(acCache()->version())->toBe($version);

    $pending->update(['status' => PaymentStatus::Refunded]);
    expect(acCache()->version())->toBe(++$version);

    Payment::factory()->refunded()->create(['subscription_id' => $subscription->id]);
    expect(acCache()->version())->toBe($version);

    Payment::factory()->paid()->create(['subscription_id' => $subscription->id]);
    expect(acCache()->version())->toBe(++$version);
});

it('does not bump the version on appointments, patients, reminders or AI calls', function (): void {
    [$therapist] = aaTherapist(['subscribed' => false]);
    $version = acCache()->version();

    $patient = aaPatient($therapist);
    aaAppointment($therapist, '2026-10-10');
    OutboundMessage::query()->create(['therapist_id' => $therapist->id, 'template_key' => 'reminder_clinic', 'status' => 'sent']);

    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create(['injury_id' => $case->id, 'patient_id' => $patient->id, 'therapist_id' => $therapist->id, 'status' => CaseAgentBriefStatus::Ready]);
    CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id, 'injury_id' => $case->id, 'patient_id' => $patient->id, 'therapist_id' => $therapist->id,
        'label' => 'request_1', 'model' => 'test', 'status' => CaseAgentBriefRequestStatus::Success, 'created_at' => now(),
    ]);

    expect(acCache()->version())->toBe($version);
});

it('orphans cached sections when the version is bumped', function (): void {
    $period = acPeriod();
    acCache()->remember('kpi_primary', $period, fn (): string => 'old');

    acCache()->bumpVersion();

    expect(acCache()->remember('kpi_primary', $period, fn (): string => 'new'))->toBe('new');
});

// --- Shared key --------------------------------------------------------------------

it('builds a key without any user in it, shared by every admin', function (): void {
    $first = User::factory()->admin()->create();
    $second = User::factory()->admin()->create();
    $version = acCache()->version();

    $this->actingAs($first);
    $keyFirst = acCache()->key('kpi_primary', acPeriod());
    $this->actingAs($second);
    $keySecond = acCache()->key('kpi_primary', acPeriod());

    expect($keyFirst)->toBe($keySecond)
        ->and($keyFirst)->toMatch('/^admin-analytics:v'.$version.':kpi_primary:[0-9a-f]{64}$/');
});

it('serves a section one admin loaded to another admin from cache', function (): void {
    aaTherapist(['payment' => 'real']);
    $first = User::factory()->admin()->create();
    $second = User::factory()->admin()->create();

    Livewire::actingAs($first)->test(Analytics::class)->assertSet('ready.kpi_primary', true);

    $this->actingAs($second);
    DB::enableQueryLog();
    foreach (AdminAnalyticsService::SECTIONS as $section) {
        app(AdminAnalyticsService::class)->section($section, acPeriod());
    }
    $queries = collect(DB::getQueryLog())->pluck('query')->reject(fn (string $sql): bool => str_contains($sql, 'cache'))->count();
    DB::disableQueryLog();

    expect($queries)->toBe(0);
});

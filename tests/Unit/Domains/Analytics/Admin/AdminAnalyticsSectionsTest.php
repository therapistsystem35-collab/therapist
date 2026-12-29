<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

beforeEach(function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

it('builds every page section on an empty platform', function (): void {
    foreach (AdminAnalyticsService::SECTIONS as $key) {
        expect(aaSection($key))->toBeArray()->not->toBeEmpty();
    }
});

it('builds every page section with data and exports a block per chart', function (): void {
    [$a] = aaTherapist(['payment' => 'real']);
    aaAppointment($a, '2026-10-10');
    $service = app(AdminAnalyticsService::class);
    $blocks = $service->exportBlocks($service->buildFilter('30_days'));

    expect(array_column($blocks, 'title'))->toContain('Key metrics (primary)', 'Platform growth', 'Subscription status', 'Therapist funnel', 'Sessions', 'When sessions happen', 'Peak hours', 'Patients per therapist', 'Sessions per therapist', 'WhatsApp messages', 'AI usage', 'Top therapists', 'Needs attention');
});

it('builds cumulative growth from a baseline before the period (not daily counts)', function (): void {
    foreach ([60, 50, 40] as $daysAgo) {
        [$t] = aaTherapist(['created_at' => now()->subDays($daysAgo)]);
        aaPatient($t, now()->subDays($daysAgo));
    }
    [$inside] = aaTherapist(['created_at' => now()->subDays(5)]);
    aaPatient($inside, now()->subDays(5));
    aaPatient($inside, now()->subDays(2));

    $growth = aaSection('growth', '30_days')['growth'];

    // 3 therapists before the window, +1 inside; 3 patients before, +2 inside.
    expect($growth['cumulative_therapists'][0])->toBe(3)
        ->and(end($growth['cumulative_therapists']))->toBe(4)
        ->and($growth['cumulative_patients'][0])->toBe(3)
        ->and(end($growth['cumulative_patients']))->toBe(5)
        ->and(array_sum($growth['new_patients']))->toBe(2)
        ->and(count($growth['labels']))->toBe(30);
});

it('never plots days after today', function (): void {
    $daily = aaSection('growth', 'custom', ['from' => '2026-10-01', 'to' => '2026-10-31'])['growth'];
    $weekly = aaSection('growth', 'custom', ['from' => '2026-10-01', 'to' => '2026-12-31'])['growth'];

    expect($daily['labels'])->toHaveCount(12)
        ->and(end($daily['labels']))->toBe('Oct 12')
        ->and($weekly['labels'])->toBe(['Sep 28', 'Oct 5', 'Oct 12']);
});

it('counts the platform as distinct accounts and one therapist as rows', function (): void {
    [$first] = aaTherapist();
    [$second] = aaTherapist();
    $account = User::factory()->patient()->create();
    aaPatient($first, now()->subDays(3), $account);
    aaPatient($second, now()->subDays(2), $account);

    $platform = aaSection('kpi_primary')['cards'];
    $one = aaSection('kpi_primary', filters: ['therapist' => $first->id])['cards'];
    $newPatients = fn (array $cards): int => collect($cards)->firstWhere('key', 'new_patients')['value'];

    expect($newPatients($platform))->toBe(1)
        ->and($newPatients($one))->toBe(1);
});

it('counts cases by injuries.therapist_id and ignores another therapist sharing the patient', function (): void {
    [$owner] = aaTherapist();
    [$other] = aaTherapist();
    $patientUser = User::factory()->patient()->create();
    $ownerRow = aaPatient($owner, account: $patientUser);
    aaPatient($other, account: $patientUser);
    Injury::factory()->forPatient($ownerRow)->create(['created_at' => now()->subDay()]);

    $cases = fn (int $therapist): int => collect(aaSection('kpi_secondary', filters: ['therapist' => $therapist])['cards'])->firstWhere('key', 'cases_opened')['value'];

    expect($cases($owner->id))->toBe(1)
        ->and($cases($other->id))->toBe(0);
});

it('splits completed sessions by therapist-confirmed and auto-completed and keeps missed and cancelled apart', function (): void {
    [$t] = aaTherapist();
    aaAppointment($t, '2026-10-10', status: 'completed', source: 'therapist');
    aaAppointment($t, '2026-10-10', status: 'completed', source: 'system');
    aaAppointment($t, '2026-10-10', status: 'completed', source: 'system');
    aaAppointment($t, '2026-10-10', status: 'missed', source: 'therapist');
    aaAppointment($t, '2026-10-10', status: 'cancelled', source: 'therapist');

    $series = aaSection('sessions')['series'];
    $index = array_search('Oct 10', $series['labels'], true);

    expect($series['confirmed'][$index])->toBe(1)
        ->and($series['auto'][$index])->toBe(2)
        ->and($series['missed'][$index])->toBe(1)
        ->and($series['cancelled'][$index])->toBe(1)
        ->and(aaSection('kpi_primary')['cards'][5]['value'])->toBe(3);
});

it('marks where status history starts when inside the range', function (): void {
    $inside = aaSection('sessions', '30_days')['series']['marker'];
    $outside = aaSection('sessions', 'custom', ['from' => '2026-10-01', 'to' => '2026-10-10'])['series']['marker'];

    expect($inside['label'])->toBe('Status history starts')
        ->and($outside)->toBeNull();
});

it('excludes cancelled sessions from the heatmap and groups other hours', function (): void {
    [$t] = aaTherapist();
    aaAppointment($t, '2026-10-06', '17:00:00', 'completed'); // Tuesday
    aaAppointment($t, '2026-10-06', '17:30:00', 'completed');
    aaAppointment($t, '2026-10-06', '17:45:00', 'cancelled');
    aaAppointment($t, '2026-10-06', '05:00:00', 'completed'); // outside 07-22

    $heat = aaSection('sessions_heatmap')['heatmap'];
    $tuesday = collect($heat['rows'])->firstWhere('day', 'Tuesday');
    $cell = collect($tuesday['cells'])->firstWhere('hour', 17);

    expect($cell['value'])->toBe(2)
        ->and($cell['level'])->toBe(5)
        ->and($tuesday['other']['value'])->toBe(1)
        ->and($heat['total'])->toBe(3)
        ->and($heat['busiest'])->toContain('Tuesday at 17:00');
});

it('spreads sessions over the half hours they run through for peak hours', function (): void {
    [$t] = aaTherapist();
    aaAppointment($t, '2026-10-06', '10:00:00')->update(['duration' => 60]);           // 10:00-11:00: slots 20, 21
    aaAppointment($t, '2026-10-07', '10:15:00')->update(['duration' => 30]);           // 10:15-10:45: 15 min in 20 and 21
    aaAppointment($t, '2026-10-06', '10:00:00', 'cancelled')->update(['duration' => 60]);
    aaAppointment($t, '2026-10-08', '23:45:00', 'missed')->update(['duration' => 60]); // cut at midnight: 15 min in 47
    aaAppointment($t, '2026-10-08', '07:00:00', 'scheduled')->update(['duration' => 30]); // slot 14

    $peak = aaSection('sessions_heatmap', 'custom', ['from' => '2026-10-01', 'to' => '2026-10-10'])['peak_hours'];
    $slots = collect($peak['slots'])->keyBy('slot');
    $days = $peak['days'];

    expect($peak['slots'])->toHaveCount(48)
        ->and(array_is_list($peak['slots']))->toBeTrue()
        ->and($days)->toBe(10)
        ->and($slots[20]['minutes'])->toBe(45)
        ->and($slots[21]['minutes'])->toBe(45)
        ->and($slots[22]['minutes'])->toBe(0)
        ->and($slots[47]['minutes'])->toBe(15)
        ->and($slots[14]['minutes'])->toBe(30)
        ->and($slots[20]['average'])->toBe(round(45 / 30 / $days, 2))
        ->and($slots[20]['level'])->toBe(5)
        ->and($slots[22]['level'])->toBe(0)
        ->and($peak['peak']['start'])->toBe('10:00')
        ->and($slots[20]['peak'])->toBeTrue()
        ->and($slots[21]['peak'])->toBeFalse()
        ->and($peak['first']['start'])->toBe('07:00')
        ->and($peak['last']['end'])->toBe('24:00')
        // Windows starting at 18, 19 and 20 all hold the 90 minutes; the earliest wins.
        ->and($peak['busiest']['from_slot'])->toBe(18)
        ->and($peak['busiest']['to_slot'])->toBe(21)
        ->and($peak['busiest']['start'])->toBe('09:00')
        ->and($peak['busiest']['end'])->toBe('11:00')
        ->and($peak['busiest']['share'])->toBe((int) round(90 / 135 * 100))
        ->and($peak['empty'])->toBeFalse();
});

it('shows an empty peak hours arc when the period has no sessions', function (): void {
    $peak = aaSection('sessions_heatmap')['peak_hours'];

    expect($peak['empty'])->toBeTrue()
        ->and($peak['peak'])->toBeNull()
        ->and($peak['busiest'])->toBeNull()
        ->and(collect($peak['slots'])->sum('minutes'))->toBe(0);
});

it('counts nothing for a session without a duration and serves both charts from one section', function (): void {
    [$t] = aaTherapist();
    aaAppointment($t, '2026-10-06', '10:15:00')->update(['duration' => 0]);

    $section = aaSection('sessions_heatmap', 'custom', ['from' => '2026-10-01', 'to' => '2026-10-10']);

    expect($section['heatmap']['total'])->toBe(1)
        ->and(collect($section['peak_hours']['slots'])->sum('minutes'))->toBe(0)
        ->and($section['peak_hours']['empty'])->toBeTrue()
        ->and($section['peak_hours']['busiest'])->toBeNull();
});

it('bins patients and sessions per subscribed therapist', function (): void {
    [$none] = aaTherapist();
    [$few] = aaTherapist();
    [$some] = aaTherapist();
    [$expired] = aaTherapist(['ends' => now()->subDay()]);
    foreach (range(1, 3) as $unused) {
        aaPatient($few);
    }
    foreach (range(1, 10) as $unused) {
        aaPatient($some);
    }
    foreach (range(1, 4) as $unused) {
        aaPatient($expired);
    }
    foreach (range(1, 12) as $unused) {
        aaAppointment($some, '2026-10-09');
    }

    $d = aaSection('distributions');

    // $some also gets 12 patients from its 12 appointments (22 in total).
    expect($d['patients']['labels'])->toBe(['0', '1 to 5', '6 to 15', '16 to 30', '31 to 60', '61+'])
        ->and($d['patients']['values'])->toBe([1, 1, 0, 1, 0, 0])
        ->and($d['patients']['total'])->toBe(3)
        ->and($d['sessions']['values'])->toBe([2, 0, 1, 0, 0, 0]);
});

it('assigns engagement segments by last seen and sessions per week', function (): void {
    [$power] = aaTherapist(['user' => ['last_seen_at' => now()->subDay()]]);
    [$active] = aaTherapist(['user' => ['last_seen_at' => now()->subDays(2)]]);
    [$atRisk] = aaTherapist(['user' => ['last_seen_at' => now()->subDays(15)]]);
    [$dormant] = aaTherapist(['user' => ['last_seen_at' => now()->subDays(45)]]);
    [$never] = aaTherapist(['user' => ['last_seen_at' => null]]);
    foreach (range(1, 45) as $i) {
        aaAppointment($power, '2026-10-09');
    }

    $segments = collect(aaSection('engagement')['segments']['slices'])->pluck('value', 'key')->all();

    expect($segments)->toBe(['power' => 1, 'active' => 1, 'at_risk' => 1, 'dormant' => 2]);
});

it('counts active this week from last_seen_at', function (): void {
    aaTherapist(['user' => ['last_seen_at' => now()->subDays(3)]]);
    aaTherapist(['user' => ['last_seen_at' => now()->subDays(9)]]);
    aaTherapist(['user' => ['last_seen_at' => null]]);

    $card = collect(aaSection('kpi_primary')['cards'])->firstWhere('key', 'active_week');

    expect($card['value'])->toBe(1);
});

it('averages revenue over therapists who paid in the window', function (): void {
    aaTherapist(['payment' => 'real', 'paid_at' => now()->subDays(2)]);
    aaTherapist(['payment' => 'real', 'paid_at' => now()->subDays(3)]);
    aaTherapist(); // subscribed, no payment: must not dilute

    $strip = aaSection('kpi_secondary')['revenue'];

    expect($strip)->toHaveCount(1)
        ->and($strip[0]['currency'])->toBe('USD')
        ->and($strip[0]['amount'])->toBe(100.0)
        ->and($strip[0]['average'])->toBe(50.0)
        ->and($strip[0]['payers'])->toBe(2);
});

it('builds the funnel from the cohort created in the period', function (): void {
    [$activated] = aaTherapist(['payment' => 'real', 'user' => ['account_claimed_at' => now()->subDay()], 'created_at' => now()->subDays(10)]);
    aaPatient($activated);
    aaAppointment($activated, '2026-10-09');
    aaTherapist(['created_at' => now()->subDays(8)]);
    aaTherapist(['created_at' => now()->subDays(90)]);
    DB::table('therapist_leads')->insert([
        ['name' => 'A', 'phone' => '+96170000001', 'phone_digits' => '96170000001', 'status' => 'not_contacted', 'source' => 'inbound', 'created_at' => now()->subDays(4), 'updated_at' => now()],
        ['name' => 'B', 'phone' => '+96170000002', 'phone_digits' => '96170000002', 'status' => 'not_contacted', 'source' => 'event', 'created_at' => now()->subDays(100), 'updated_at' => now()],
    ]);

    $steps = collect(aaSection('engagement')['funnel']['steps'])->pluck('value', 'key')->all();

    expect($steps)->toBe(['leads' => 1, 'signed_up' => 2, 'activated' => 1, 'paying' => 1]);
});

it('lists each therapist once with the highest priority reason and the others as extra', function (): void {
    // Expiring in 3 days and inactive: reason 1. Seen before, so claimed, but no patient yet (created long ago).
    [$both] = aaTherapist(['ends' => now()->addDays(3), 'created_at' => now()->subDays(40), 'user' => ['last_seen_at' => now()->subDays(20)]]);
    [$grace] = aaTherapist(['ends' => now()->subDay(), 'user' => ['last_seen_at' => now()]]);
    [$healthy] = aaTherapist(['payment' => 'real', 'user' => ['last_seen_at' => now(), 'account_claimed_at' => now()->subDays(30)], 'created_at' => now()->subDays(60)]);
    aaPatient($healthy);
    aaAppointment($healthy, '2026-10-10');

    $rows = collect(aaSection('attention')['rows']);
    $name = fn (User $u): string => trim($u->first_name.' '.$u->last_name);
    $bothRow = $rows->firstWhere('name', $name($both));

    expect($rows->pluck('profile_id')->unique()->count())->toBe($rows->count())
        ->and($bothRow['reason'])->toBe('expiring_inactive')
        ->and($bothRow['extra'])->toContain('No patient yet')
        ->and($rows->firstWhere('name', $name($grace))['reason'])->toBe('in_grace')
        ->and($rows->pluck('name'))->not->toContain($name($healthy));
});

it('ranks top therapists per measure and hides them for a single therapist', function (): void {
    [$busy] = aaTherapist();
    [$quiet] = aaTherapist();
    foreach (range(1, 3) as $i) {
        aaAppointment($busy, '2026-10-09');
    }
    aaAppointment($quiet, '2026-10-09');

    $top = aaSection('top');
    $single = aaSection('top', filters: ['therapist' => $busy->id]);

    expect(array_column($top['metrics']['sessions']['rows'], 'value'))->toBe([3, 1])
        ->and($top['metrics']['sessions']['rows'][0]['name'])->toBe(trim($busy->first_name.' '.$busy->last_name))
        ->and($top['hidden'])->toBeFalse()
        ->and($single['hidden'])->toBeTrue();
});

it('builds whatsapp and ai usage series', function (): void {
    [$t] = aaTherapist();
    $message = fn (string $sid, string $template, string $status, int $daysAgo, array $extra = []): array => array_merge([
        'therapist_id' => $t->id, 'template_key' => $template, 'provider_sid' => $sid, 'status' => $status,
        'sent_at' => now()->subDays($daysAgo), 'delivered_at' => null, 'failed_at' => null,
        'created_at' => now()->subDays($daysAgo), 'updated_at' => now(),
    ], $extra);
    DB::table('outbound_messages')->insert([
        $message('SM1', 'reminder_clinic', 'delivered', 2, ['delivered_at' => now()->subDays(2)]),
        $message('SM2', 'reminder_clinic', 'failed', 2, ['failed_at' => now()->subDays(2)]),
        $message('SM3', 'activation', 'sent', 1),
    ]);

    $usage = aaSection('usage')['whatsapp'];
    $index = array_search('Oct 10', $usage['labels'], true);

    expect($usage['groups']['all']['sent'][$index])->toBe(2)
        ->and($usage['groups']['all']['failed'][$index])->toBe(1)
        ->and($usage['groups']['reminder_clinic']['delivered'][$index])->toBe(1)
        ->and($usage['groups']['activation']['sent'][$index + 1])->toBe(1)
        ->and($usage['groups']['all']['delivered'][0])->toBeNull()
        ->and($usage['stats']['failed'])->toBe(1)
        ->and($usage['stats']['success_rate'])->toBe(66.7);
});

it('falls back to the audit log for messages sent before outbound tracking', function (): void {
    [$t] = aaTherapist();
    $appointment = aaAppointment($t, '2026-10-09');
    DB::table('audit_logs')->insert([
        'action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $appointment->id,
        'new_values' => json_encode(['location_type' => 'private']), 'created_at' => now()->subDays(3),
    ]);

    $usage = aaSection('usage')['whatsapp'];

    expect(array_sum($usage['groups']['reminder_private']['sent']))->toBe(1)
        ->and(array_sum($usage['groups']['reminder_clinic']['sent']))->toBe(0)
        ->and($usage['delivery_tracked'])->toBeFalse();
});

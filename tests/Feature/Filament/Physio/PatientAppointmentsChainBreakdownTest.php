<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientAppointmentsChain;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Physio patient > Appointments: the "15 visits · 9 completed · …" header, its counts as
 * status filters, and the status filter working with the date filter. "Now" is
 * 2026-11-04 12:00 Asia/Beirut. The rows themselves are hidden by Alpine (x-show), which
 * Pest does not run, so the list checks read the per-row filter inputs the page renders.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'Asia/Beirut'));

    $this->therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $this->therapist->id, 'timezone' => 'Asia/Beirut']);
    $this->patient = makePatient((int) $this->therapist->id);
    $this->actingAs($this->therapist);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function breakdownAppt(array $overrides = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create(array_merge([
        'therapist_id' => test()->therapist->id,
        'patient_id' => test()->patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => '2026-10-01',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'completed',
    ], $overrides));
}

/** Sarah-like chain: 2 completed, 1 cancelled, 1 missed, 1 upcoming, 1 past still scheduled, 1 later today. */
function breakdownChain(): void
{
    breakdownAppt(['date' => '2026-10-30']);
    breakdownAppt(['date' => '2026-10-30', 'time' => '16:00:00', 'status' => 'cancelled']);
    breakdownAppt(['date' => '2026-10-20']);
    breakdownAppt(['date' => '2026-10-15', 'status' => 'missed']);
    breakdownAppt(['date' => '2026-10-12', 'time' => '22:01:00', 'status' => 'scheduled']);
    breakdownAppt(['date' => '2026-11-17', 'time' => '13:00:00', 'status' => 'scheduled']);
    breakdownAppt(['date' => '2026-11-04', 'time' => '15:00:00', 'status' => 'scheduled']);
}

/**
 * @param  array<string, string>  $query
 */
function breakdownPage(array $query = []): Testable
{
    return Livewire::withQueryParams(array_merge(['patient_id' => EncryptedId::encode((int) test()->patient->id)], $query))
        ->test(PatientAppointmentsChain::class);
}

/** The header line as its pieces (the name, then each button), joined with " · ". */
function breakdownHeader(Testable $page): string
{
    preg_match('/<p class="pac-sub pac-stats">(.*?)<\/p>/s', $page->html(), $match);
    preg_match_all('/<(?:span class="pac-stats__name"|button)[^>]*>(.*?)<\/(?:span|button)>/s', $match[1] ?? '', $pieces);

    return implode(' · ', array_map(fn (string $piece): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($piece), ENT_QUOTES))), $pieces[1]));
}

/**
 * The rows with the date, status and upcoming flag the Alpine filter reads.
 *
 * @return list<array{0: string, 1: string, 2: bool}>
 */
function breakdownRows(Testable $page): array
{
    preg_match_all('/data-date="([^"]+)"\s+data-status="([^"]+)"\s+data-upcoming="([01])"/', $page->html(), $matches, PREG_SET_ORDER);

    return array_map(fn (array $m): array => [$m[1], $m[2], $m[3] === '1'], $matches);
}

/**
 * Which header buttons render pressed: 'all' for the total, else the pill of the count.
 *
 * @return list<string>
 */
function breakdownPressed(Testable $page): array
{
    preg_match_all('/class="pac-stats__chip pac-stats__chip--([a-z]+)[^"]*"\s+aria-pressed="true"/', $page->html(), $matches);

    return $matches[1];
}

/** What the page's Alpine matchesFilter() shows for the current filters (mirrors the view). */
function breakdownVisible(Testable $page): array
{
    $date = $page->get('filterDate');
    $status = $page->get('filterStatus');

    return array_values(array_filter(breakdownRows($page), function (array $row) use ($date, $status): bool {
        [$rowDate, $rowStatus, $upcoming] = $row;
        if ($date !== null && $date !== $rowDate) {
            return false;
        }

        return $status === null || ($status === 'upcoming' ? $upcoming : $status === $rowStatus);
    }));
}

it('shows the name, the total and every non-zero count', function (): void {
    breakdownChain();
    $name = test()->patient->fullName();

    expect(breakdownHeader(breakdownPage()))->toBe("{$name} · 7 visits · 2 completed · 1 cancelled · 1 missed · 2 upcoming");
});

it('hides a zero count and says 1 visit', function (): void {
    breakdownAppt();
    $name = test()->patient->fullName();

    $header = breakdownHeader(breakdownPage());

    expect($header)->toBe("{$name} · 1 visit · 1 completed")
        ->not->toContain('cancelled')
        ->not->toContain('missed')
        ->not->toContain('upcoming');
});

it('shows only the total for an empty chain', function (): void {
    $name = test()->patient->fullName();

    expect(breakdownHeader(breakdownPage()))->toBe("{$name} · 0 visits");
});

it('makes each count a toggle that filters the list and clears on a second press', function (): void {
    breakdownChain();
    $page = breakdownPage();

    $page->assertSeeHtml('x-on:click="toggleStatus(\'upcoming\')"');
    // No status picked: the total is the pressed button, every count is in its status colors.
    expect(breakdownPressed($page))->toBe(['all'])
        ->and($page->html())->toContain('pac-stats__chip pac-stats__chip--completed d-status-pill completed')
        ->toContain('pac-stats__chip pac-stats__chip--scheduled d-status-pill scheduled');

    // The click sets filterStatus through the live entangle.
    $page->set('filterStatus', 'upcoming');
    expect(breakdownVisible($page))->toBe([
        ['2026-11-17', 'scheduled', true],
        ['2026-11-04', 'scheduled', true],
    ]);
    expect(breakdownPressed($page))->toBe(['scheduled']);

    $page->set('filterStatus', 'cancelled');
    expect(breakdownVisible($page))->toBe([['2026-10-30', 'cancelled', false]]);

    $page->set('filterStatus', null);
    expect(breakdownVisible($page))->toHaveCount(7)
        ->and(breakdownHeader($page))->toContain('7 visits')
        ->and(breakdownPressed($page))->toBe(['all']);
});

it('makes the total a button that shows every status again', function (): void {
    breakdownChain();
    $page = breakdownPage(['status' => 'missed']);

    expect(breakdownPressed($page))->toBe(['missed'])
        ->and($page->html())->toContain('x-on:click="filterStatus = null"');

    // The total's click.
    $page->set('filterStatus', null);
    expect(breakdownPressed($page))->toBe(['all'])
        ->and(breakdownVisible($page))->toHaveCount(7);
});

it('counts follow the date filter, and the status filter combines with it', function (): void {
    breakdownChain();
    $name = test()->patient->fullName();

    $page = breakdownPage(['date' => '2026-10-30']);
    expect(breakdownHeader($page))->toBe("{$name} · 2 visits · 1 completed · 1 cancelled")
        ->and(breakdownVisible($page))->toHaveCount(2);

    $page->set('filterStatus', 'completed');
    expect(breakdownVisible($page))->toBe([['2026-10-30', 'completed', false]])
        // The status narrows the list, never the counts.
        ->and(breakdownHeader($page))->toBe("{$name} · 2 visits · 1 completed · 1 cancelled");

    $page->set('filterDate', '2026-10-20');
    expect(breakdownHeader($page))->toBe("{$name} · 1 visit · 1 completed")
        ->and(breakdownVisible($page))->toBe([['2026-10-20', 'completed', false]]);
});

it('reads both filters from the URL and drops values it does not know', function (): void {
    breakdownChain();

    breakdownPage(['date' => '2026-10-30', 'status' => 'missed'])
        ->assertSet('filterDate', '2026-10-30')
        ->assertSet('filterStatus', 'missed')
        ->assertSee('No missed visits on this day');

    breakdownPage(['date' => '30-10-2026', 'status' => 'scheduled'])
        ->assertSet('filterDate', null)
        ->assertSet('filterStatus', null);

    breakdownPage()->set('filterDate', '2026-02-31')->assertSet('filterDate', null);
});

it('badges Upcoming by the rule: scheduled and starting after now, later today shows Today only', function (): void {
    breakdownChain();
    breakdownAppt(['date' => '2026-11-25', 'status' => 'cancelled']);

    $page = breakdownPage();
    $html = $page->html();

    expect(breakdownRows($page))->toContain(['2026-11-25', 'cancelled', false])
        ->toContain(['2026-10-12', 'scheduled', false])
        ->toContain(['2026-11-04', 'scheduled', true]);

    // One Upcoming flag (Nov 17); later today wears Today; the cancelled future visit has none.
    expect(substr_count($html, 'pac-card__flag pac-card__flag--upcoming'))->toBe(1)
        ->and(substr_count($html, '<span class="pac-card__flag">Today</span>'))->toBe(1);
});

it("never counts another therapist's appointments", function (): void {
    breakdownAppt();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    breakdownAppt(['therapist_id' => $other->id, 'status' => 'cancelled']);

    expect(breakdownHeader(breakdownPage()))->toEndWith('· 1 visit · 1 completed');
});

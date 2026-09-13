<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Appointments;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

// ─────────────────────────────────────────────────────────────────────────────
// Fixture helpers — local to this file, no shared state across tests
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @return array{0: User, 1: TherapistProfile}
 */
function apptPageMakeTherapist(): array
{
    $user = User::factory()->therapist()->create([
        'email' => 'physio-'.uniqid().'@theralink.test',
    ]);
    $therapist = TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);

    return [$user, $therapist];
}

function apptPageMakePatient(TherapistProfile $therapist): Patient
{
    $patientUser = User::factory()->patient()->create();

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

/**
 * Matches Appointments::patientUserDisplayName() — first, optional middle, last.
 */
function apptPagePatientDisplayName(App\Domains\Users\Models\User $user): string
{
    return trim(collect([
        $user->first_name,
        $user->middle_name,
        $user->last_name,
    ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
}

function apptPageSetNewTime(Livewire\Features\SupportTesting\Testable $component, string $time24): Livewire\Features\SupportTesting\Testable
{
    [$hourPart, $minutePart] = array_pad(explode(':', $time24), 2, '00');
    $hour24 = (int) $hourPart;
    $period = $hour24 >= 12 ? 'PM' : 'AM';
    $hour12 = $hour24 % 12;

    if ($hour12 === 0) {
        $hour12 = 12;
    }

    return $component
        ->set('newTimeHour', (string) $hour12)
        ->set('newTimeMinute', str_pad((string) (int) $minutePart, 2, '0', STR_PAD_LEFT))
        ->set('newTimePeriod', $period);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function apptPageMakeAppt(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-05-26',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

/**
 * FullCalendar exclusive end: rangeEnd is the first day after the inclusive window.
 *
 * @return list<array<string, mixed>>
 */
function apptPageCalendarEvents(Appointments $page, string $rangeStart, string $rangeEndExclusive): array
{
    return $page->getCalendarEvents($rangeStart, $rangeEndExclusive);
}

/**
 * @return list<int>
 */
function apptPageCalendarEventIds(Appointments $page, string $rangeStart, string $rangeEndExclusive): array
{
    return collect(apptPageCalendarEvents($page, $rangeStart, $rangeEndExclusive))
        ->pluck('extendedProps.appointment_id')
        ->map(static fn (mixed $id): int => (int) $id)
        ->values()
        ->all();
}

beforeEach(function (): void {
    // Freeze "today" so stat cards and `goToday` resolve to a known date.
    Carbon::setTestNow(Carbon::create(2026, 5, 27, 12, 0, 0)); // Wed May 27, 2026
    cache()->flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

// ═════════════════════════════════════════════════════════════════════════════
// Page render + auth
// ═════════════════════════════════════════════════════════════════════════════

it('renders the appointments page for an authenticated therapist', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->assertStatus(200)
        ->assertSee('Appointments');
});

it('loads the calendar bundle once per SPA session and registers a teardown guard', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $html = $this->get(Appointments::getUrl(panel: 'physio'))->assertOk()->getContent();

    expect($html)
        ->toMatch('/<script(?=[^>]*data-navigate-once)[^>]*appointments-calendar|<script(?=[^>]*appointments-calendar)[^>]*data-navigate-once/')
        ->and(file_get_contents(resource_path('js/filament/appointments-calendar.js')))
        ->toContain('window.__physioCalendarInit')
        ->toContain("document.addEventListener('livewire:navigating', onAppointmentsNavigating)")
        ->toContain('unbindCalendarNavHandlers');
});

it('shows the stat strip labels on the page', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->assertSee('Today')
        ->assertSee('Remaining')
        ->assertSee('Missed');
});

it('renders in day view by default', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->assertSet('calendarView', 'day');
});

it('mount pins the calendar to today', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    // Frozen clock in beforeEach: Wed May 27, 2026.
    Livewire::test(Appointments::class)
        ->assertSet('currentYear', 2026)
        ->assertSet('currentMonth', 5)
        ->assertSet('currentDay', 27)
        ->assertSet('calendarView', 'day');
});

// ═════════════════════════════════════════════════════════════════════════════
// Stat cards — wired to real DB counts via the repository
// ═════════════════════════════════════════════════════════════════════════════

describe('stat cards', function () {

    // Frozen clock (set in beforeEach): Wed May 27, 2026.
    // Stat-card week boundaries are Sun-Sat to match the calendar grid:
    //   weekStart = 2026-05-24 (Sun), weekEnd = 2026-05-30 (Sat).

    it('counts every appointment on today regardless of status', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Today (2026-05-27) — all four count.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Missed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '12:00:00', 'status' => AppointmentStatus::Cancelled->value]);
        // Yesterday — excluded.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getTodayCount())->toBe(4);
    });

    it('counts only scheduled appointments from today through end of week', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Past day in same week — excluded (today-forward only).
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Today — counted.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Tomorrow scheduled — counted.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-28', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Future this week but COMPLETED — excluded (status filter).
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-29', 'time' => '09:00:00', 'status' => AppointmentStatus::Completed->value]);
        // Saturday end-of-week — counted (inclusive).
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-30', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Next week — excluded.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-31', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getRemainingWeekCount())->toBe(3);
    });

    it('counts missed appointments across the full Sun-Sat week', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Sun (start of week) missed.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-24', 'time' => '09:00:00', 'status' => AppointmentStatus::Missed->value]);
        // Today missed.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Missed->value]);
        // Sat (end of week) missed.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-30', 'time' => '09:00:00', 'status' => AppointmentStatus::Missed->value]);
        // Other statuses this week — excluded.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '09:00:00', 'status' => AppointmentStatus::Cancelled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Next week missed — excluded.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-31', 'time' => '09:00:00', 'status' => AppointmentStatus::Missed->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getMissedWeekCount())->toBe(3);
    });

    it('isolates the today count to the acting therapist', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        [, $other] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $otherPatient = apptPageMakePatient($other);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00']);
        apptPageMakeAppt($other, $otherPatient, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getTodayCount())->toBe(1);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Calendar data — FullCalendar getCalendarEvents path
// ═════════════════════════════════════════════════════════════════════════════

describe('calendar range reads', function () {

    it('returns this therapist appointments for a month range only', function (): void {
        [$user1, $therapist1] = apptPageMakeTherapist();
        [, $therapist2] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist1);
        $p2 = apptPageMakePatient($therapist2);

        $mineA = apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-10', 'time' => '09:00:00']);
        $mineB = apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-10', 'time' => '10:00:00']);
        $foreign = apptPageMakeAppt($therapist2, $p2, ['date' => '2026-05-10', 'time' => '11:00:00']);

        actingAs($user1);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-01',
            '2026-06-01',
        );

        expect($ids)->toContain($mineA->id, $mineB->id)
            ->and($ids)->not->toContain($foreign->id)
            ->and($ids)->toHaveCount(2);
    });

    it('returns appointments for a day sorted by start time', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $late = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00']);
        $early = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00']);

        actingAs($user);

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($events)->toHaveCount(2);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($early->id);
        expect($events[1]['extendedProps']['appointment_id'])->toBe($late->id);
        expect($events[0]['title'])->not->toBeEmpty();
    });

    it('returns empty for a day with no appointments', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        expect(apptPageCalendarEvents(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-15',
            '2026-05-16',
        ))->toBeEmpty();
    });

    it('exposes every appointment in a multi-day week window', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $a = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '09:00:00']);
        $b = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '10:00:00']);
        $c = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '11:00:00']);
        $d = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00']);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($ids)->toContain($a->id, $b->id, $c->id, $d->id)
            ->and($ids)->toHaveCount(4);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Therapist isolation — every read query is scoped
// ═════════════════════════════════════════════════════════════════════════════

it('hides another therapist appointments from getCalendarEvents', function (): void {
    [$user1, $therapist1] = apptPageMakeTherapist();
    [, $therapist2] = apptPageMakeTherapist();

    $p1 = apptPageMakePatient($therapist1);
    $p2 = apptPageMakePatient($therapist2);

    $mine = apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
    $foreign = apptPageMakeAppt($therapist2, $p2, ['date' => '2026-05-27', 'time' => '09:00:00']);

    actingAs($user1);

    $ids = apptPageCalendarEventIds(
        Livewire::test(Appointments::class)->instance(),
        '2026-05-27',
        '2026-05-28',
    );

    expect($ids)->toBe([$mine->id])
        ->and($ids)->not->toContain($foreign->id);
});

describe('location_type drag preservation', function (): void {
    it('preserves location_type when dragging an appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled->value,
            'location_type' => AppointmentLocationType::Private->value,
        ]);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-05', '12:00')
            ->assertReturned(true);

        expect($appt->fresh()->location_type)->toBe(AppointmentLocationType::Private);
    });

    it('preserves therapist_location_id when dragging a clinic appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $location = $therapist->locations()->create([
            'name' => 'Verdun Clinic',
            'is_default' => true,
        ]);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled->value,
            'location_type' => AppointmentLocationType::Clinic->value,
            'therapist_location_id' => $location->id,
        ]);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-05', '12:00')
            ->assertReturned(true);

        $fresh = $appt->fresh();
        expect($fresh->location_type)->toBe(AppointmentLocationType::Clinic)
            ->and($fresh->therapist_location_id)->toBe($location->id)
            ->and($fresh->time)->toStartWith('12:00');
    });
});

it('completeAppointment marks the appointment completed for this therapist', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('completeAppointment', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();

    expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
});

it('cancelAppointment cancels the appointment for this therapist', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('cancelAppointment', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();

    expect($appt->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('markNoShow marks the appointment as missed for this therapist', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('markNoShow', $appt->id)
        ->assertNotified();

    expect($appt->fresh()->status)->toBe(AppointmentStatus::Missed);
});

it('rescheduleToActive reverts a completed appointment to scheduled', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'status' => AppointmentStatus::Completed->value,
        'date' => '2026-05-28',
    ]);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('rescheduleToActive', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();

    expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('rescheduleToActive surfaces service exceptions as an error notification', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    // Already scheduled — revertToScheduled should reject.
    $appt = apptPageMakeAppt($therapist, $patient, [
        'status' => AppointmentStatus::Scheduled->value,
        'date' => '2026-05-28',
    ]);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('rescheduleToActive', $appt->id)
        ->assertNotified();

    expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('deleteAppointment deletes the appointment for this therapist', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('deleteAppointment', $appt->id)
        ->assertNotified();

    expect(AppointmentSchedule::query()->whereKey($appt->id)->exists())->toBeFalse();
});

// ═════════════════════════════════════════════════════════════════════════════
// Detail panel
// ═════════════════════════════════════════════════════════════════════════════

it('opens and closes the detail panel for an appointment owned by this therapist', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openDetail', $appt->id)
        ->assertSet('showDetail', true)
        ->assertSet('detailApptId', $appt->id)
        ->call('closeDetail')
        ->assertSet('showDetail', false)
        ->assertSet('detailApptId', 0);
});

it('renders the clinic location badge in the detail panel', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openDetail', $appt->id)
        ->assertSee('appt-loc-badge', false)
        ->assertSee('Clinic');
});

it('renders the private location badge in the detail panel', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openDetail', $appt->id)
        ->assertSee('appt-loc-badge', false)
        ->assertSee('Private');
});

it('still shows a soft-deleted location name in the detail panel for a past appointment', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);

    $location = $therapist->locations()->create([
        'name' => 'Old Downtown Clinic',
        'is_default' => false,
    ]);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);
    $location->delete(); // soft delete — the clinic was closed/renamed later

    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->call('openDetail', $appt->id);

    $events = $component->instance()->getCalendarEvents('2026-05-26', '2026-05-27');
    $event = collect($events)->first(
        static fn (array $event): bool => (int) ($event['extendedProps']['appointment_id'] ?? 0) === (int) $appt->id,
    );

    expect($event)->not->toBeNull()
        ->and($event['extendedProps']['detail']['locationLabel'] ?? null)->toBe('Old Downtown Clinic');
});

it('returns null from getDetailAppointment for an appointment owned by another therapist', function (): void {
    [$user1, $therapist1] = apptPageMakeTherapist();
    [, $therapist2] = apptPageMakeTherapist();
    $p2 = apptPageMakePatient($therapist2);
    $foreignAppt = apptPageMakeAppt($therapist2, $p2);

    actingAs($user1);

    $component = Livewire::test(Appointments::class)
        ->set('detailApptId', $foreignAppt->id);

    expect($component->instance()->getDetailAppointment())->toBeNull();
});

it('returns null from getDetailAppointment when no id is set', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->set('detailApptId', 0);

    expect($component->instance()->getDetailAppointment())->toBeNull();
});

// Case/injury picker removed from the appointments slide-over (scheduling-only).

// ═════════════════════════════════════════════════════════════════════════════
// Cache invalidation
// ═════════════════════════════════════════════════════════════════════════════

it('populates every stat-card cache key after the first render', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    actingAs($user);

    // Cache is flushed in beforeEach — no entries exist yet.
    expect(cache()->has("therapist:{$therapist->user_id}:appt_today_count"))->toBeFalse();
    expect(cache()->has("therapist:{$therapist->user_id}:appt_remaining_week"))->toBeFalse();
    expect(cache()->has("therapist:{$therapist->user_id}:appt_missed_week"))->toBeFalse();

    Livewire::test(Appointments::class);

    expect(cache()->has("therapist:{$therapist->user_id}:appt_today_count"))->toBeTrue();
    expect(cache()->has("therapist:{$therapist->user_id}:appt_remaining_week"))->toBeTrue();
    expect(cache()->has("therapist:{$therapist->user_id}:appt_missed_week"))->toBeTrue();
});

it('clears the stat-card cache after completing an appointment', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);

    Livewire::test(Appointments::class)->call('completeAppointment', $appt->id);

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->not->toBe(999);
});

it('clears the stat-card cache after cancelling an appointment', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);

    Livewire::test(Appointments::class)->call('cancelAppointment', $appt->id);

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->not->toBe(999);
});

it('clears the stat-card cache after marking an appointment as no-show', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);

    Livewire::test(Appointments::class)->call('markNoShow', $appt->id);

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->not->toBe(999);
});

it('clears the stat-card cache after deleting an appointment', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);

    Livewire::test(Appointments::class)->call('deleteAppointment', $appt->id);

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->not->toBe(999);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->not->toBe(999);
});

// ═════════════════════════════════════════════════════════════════════════════
// Navigation
// ═════════════════════════════════════════════════════════════════════════════

it('navigates to the next month', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 5)
        ->set('currentYear', 2026)
        ->call('navigateNext')
        ->assertSet('currentMonth', 6)
        ->assertSet('currentYear', 2026);
});

it('navigates to the previous month', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 5)
        ->set('currentYear', 2026)
        ->call('navigatePrev')
        ->assertSet('currentMonth', 4)
        ->assertSet('currentYear', 2026);
});

it('goes to today using the frozen test clock and forces day view', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    // Start in month view to confirm goToday() flips it back to day.
    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->call('goToday')
        ->assertSet('currentYear', 2026)
        ->assertSet('currentMonth', 5)
        ->assertSet('currentDay', 27)
        ->assertSet('calendarView', 'day');
});

it('switches to the day view via switchToDay', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('switchToDay', 2026, 5, 28)
        ->assertSet('calendarView', 'day')
        ->assertSet('currentYear', 2026)
        ->assertSet('currentMonth', 5)
        ->assertSet('currentDay', 28);
});

it('clamps the day when month navigation lands on a shorter month', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentYear', 2026)
        ->set('currentMonth', 1)
        ->set('currentDay', 31)
        ->call('navigateNext')
        ->assertSet('currentMonth', 2)
        ->assertSet('currentDay', 28);
});

it('updates calendarView via changeCalendarView without changing the anchor date', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 27)
        ->set('calendarView', 'day')
        ->call('changeCalendarView', 'month')
        ->assertSet('calendarView', 'month')
        ->assertSet('currentDay', 27);
});

it('formats month / week / day titles for the calendar header', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 27)
        ->set('calendarView', 'month');

    expect($component->instance()->getCalendarTitle())->toBe('May 2026');

    $component->set('calendarView', 'week');
    expect($component->instance()->getCalendarTitle())->toBe('May 24 – May 30, 2026');

    $component->set('calendarView', 'day');
    expect($component->instance()->getCalendarTitle())->toBe('Wed, May 27 2026');
});

// ═════════════════════════════════════════════════════════════════════════════
// Status filter — FullCalendar getCalendarEvents
// ═════════════════════════════════════════════════════════════════════════════

describe('status filter', function () {

    it('shows only scheduled when status filter is scheduled', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $scheduled = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)->set('statusFilter', 'scheduled')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($events)->toHaveCount(1);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($scheduled->id);
        expect($events[0]['extendedProps']['status'])->toBe(AppointmentStatus::Scheduled->value);
    });

    it('shows only completed when status filter is completed', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        $completed = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('statusFilter', 'completed')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$completed->id]);
    });

    it('shows only cancelled when status filter is cancelled', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        $cancelled = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('statusFilter', 'cancelled')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$cancelled->id]);
    });

    it('shows only missed when status filter is missed', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        $missed = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Missed->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('statusFilter', 'missed')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$missed->id]);
    });

    it('shows all appointments when status filter is all', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        expect(apptPageCalendarEvents(
            Livewire::test(Appointments::class)->set('statusFilter', 'all')->instance(),
            '2026-05-27',
            '2026-05-28',
        ))->toHaveCount(3);
    });

    it('status filter applies across a week window', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $scheduled = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        $completed = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('statusFilter', 'scheduled')->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($ids)->toContain($scheduled->id)
            ->and($ids)->not->toContain($completed->id);
    });

    it('status filter applies across a month window', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $scheduled = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        $completed = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('statusFilter', 'scheduled')->instance(),
            '2026-05-01',
            '2026-06-01',
        );

        expect($ids)->toContain($scheduled->id)
            ->and($ids)->not->toContain($completed->id)
            ->and($ids)->toHaveCount(1);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Location filter — mirrors statusFilter Pattern D wiring
// ═════════════════════════════════════════════════════════════════════════════

describe('location filter', function () {

    it('shows only clinic when location filter is clinic', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $clinic = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)->set('locationFilter', 'clinic')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($events)->toHaveCount(1);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($clinic->id);
        expect($events[0]['extendedProps']['location_type'])->toBe(AppointmentLocationType::Clinic->value);
    });

    it('shows only private when location filter is private', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        $private = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('locationFilter', 'private')->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$private->id]);
    });

    it('shows both location types when location filter is all', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        expect(apptPageCalendarEvents(
            Livewire::test(Appointments::class)->set('locationFilter', 'all')->instance(),
            '2026-05-27',
            '2026-05-28',
        ))->toHaveCount(2);
    });

    it('location filter combines with status filter (both applied together)', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $match = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'status' => AppointmentStatus::Scheduled->value,
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
            'status' => AppointmentStatus::Completed->value,
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '11:00:00',
            'status' => AppointmentStatus::Scheduled->value,
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)
                ->set('statusFilter', 'scheduled')
                ->set('locationFilter', 'clinic')
                ->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($events)->toHaveCount(1);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($match->id);
        expect($events[0]['extendedProps']['status'])->toBe(AppointmentStatus::Scheduled->value);
        expect($events[0]['extendedProps']['location_type'])->toBe(AppointmentLocationType::Clinic->value);
    });

    it('location filter applies to calendar events via getCalendarEvents', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $clinic = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        $private = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->set('locationFilter', 'private')
            ->instance()
            ->getCalendarEvents('2026-05-27', '2026-05-28');

        $ids = collect($events)->pluck('extendedProps.appointment_id')->all();

        expect($ids)->toContain($private->id)
            ->and($ids)->not->toContain($clinic->id);
    });

    it('changing location filter dispatches appointments-updated', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('locationFilter', 'clinic')
            ->assertDispatched('appointments-updated');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Toolbar patient filter
// ═════════════════════════════════════════════════════════════════════════════

describe('toolbar patient filter', function () {

    it('selecting a toolbar patient filters calendar events to that patient only', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        $mine = apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        $other = apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->set('toolbarSelectedPatientId', $p1->id)->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$mine->id])
            ->and($ids)->not->toContain($other->id);
    });

    it('clearing toolbar patient filter shows all patients again', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        $a = apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        $b = apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('toolbarSelectedPatientId', $p1->id);

        expect(apptPageCalendarEventIds($component->instance(), '2026-05-27', '2026-05-28'))
            ->toBe([$a->id]);

        $component->call('clearToolbarPatient');

        $ids = apptPageCalendarEventIds($component->instance(), '2026-05-27', '2026-05-28');
        expect($ids)->toContain($a->id, $b->id)->and($ids)->toHaveCount(2);
        expect($component->get('toolbarSelectedPatientId'))->toBe(0);
        expect($component->get('toolbarPatientSearch'))->toBe('');
    });

    it('typing after a selected patient clears selection, refetches calendar, and dispatches appointments-updated', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        $a = apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        $b = apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->call('selectToolbarPatient', $p1->id, 'Patient One')
            ->assertSet('toolbarSelectedPatientId', $p1->id)
            ->assertDispatched('appointments-updated');

        expect(apptPageCalendarEventIds($component->instance(), '2026-05-27', '2026-05-28'))
            ->toBe([$a->id]);

        $component
            ->set('toolbarPatientSearch', 'Pa')
            ->assertSet('toolbarSelectedPatientId', 0)
            ->assertDispatched('appointments-updated');

        $ids = apptPageCalendarEventIds($component->instance(), '2026-05-27', '2026-05-28');
        expect($ids)->toContain($a->id, $b->id)->and($ids)->toHaveCount(2);
    });

    it('changing status filter dispatches appointments-updated', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('statusFilter', 'scheduled')
            ->assertDispatched('appointments-updated');
    });

    it('patient filter combined with status filter works correctly', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        $match = apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Scheduled->value]);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)
                ->set('toolbarSelectedPatientId', $p1->id)
                ->set('statusFilter', 'scheduled')
                ->instance(),
            '2026-05-27',
            '2026-05-28',
        );

        expect($ids)->toBe([$match->id]);
    });

    it('updatedToolbarPatientSearch returns matching patients with phone', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();

        $match = apptPageMakePatient($therapist);
        $match->user->update([
            'first_name' => 'Toolbar',
            'last_name' => 'Search',
            'phone' => '+1-555-7777',
        ]);

        $noise = apptPageMakePatient($therapist);
        $noise->user->update(['first_name' => 'Other', 'last_name' => 'Person']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', 'toolbar');

        $results = $component->get('toolbarPatientResults');

        expect($results)->toHaveCount(1)
            ->and($results[0]['id'])->toBe($match->id)
            ->and($results[0]['name'])->toBe(apptPagePatientDisplayName($match->user->fresh()))
            ->and($results[0]['phone'])->toBe('+1-555-7777');
    });

    it('updatedToolbarPatientSearch returns empty for terms shorter than 2 chars', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $patient->user->update(['first_name' => 'Toolbar', 'last_name' => 'Search']);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', 't')
            ->assertSet('toolbarPatientResults', [])
            ->assertSet('toolbarSelectedPatientId', 0);
    });

    it('selectToolbarPatient sets id, mirrors name, clears results', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $patient->user->update(['first_name' => 'Toolbar', 'last_name' => 'Search']);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', 'toolbar')
            ->call('selectToolbarPatient', $patient->id, 'Toolbar Search')
            ->assertSet('toolbarSelectedPatientId', $patient->id)
            ->assertSet('toolbarPatientSearch', 'Toolbar Search')
            ->assertSet('toolbarPatientResults', []);
    });

    it('selectToolbarPatient accepts patient names containing quotes and backslashes', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $patient->user->update(['first_name' => "Sean O'Brien", 'last_name' => 'Test\\Name']);

        $displayName = (($patient->user->fresh()?->fullName() ?? ''));

        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', "o'brien")
            ->call('selectToolbarPatient', $patient->id, $displayName)
            ->assertSet('toolbarSelectedPatientId', $patient->id)
            ->assertSet('toolbarPatientSearch', $displayName)
            ->assertSet('toolbarPatientResults', []);
    });

    it('toolbar search by phone finds the correct patient', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();

        $match = apptPageMakePatient($therapist);
        $match->user->update([
            'first_name' => 'PhoneMatch',
            'last_name' => 'Test',
            'phone' => '+1-555-9876',
        ]);

        $noise = apptPageMakePatient($therapist);
        $noise->user->update([
            'first_name' => 'Other',
            'last_name' => 'Patient',
            'phone' => '+1-555-0001',
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', '9876');

        $ids = collect($component->get('toolbarPatientResults'))->pluck('id')->all();

        expect($ids)->toContain($match->id);
        expect($ids)->not->toContain($noise->id);
    });

    it('toolbar search never returns another therapist patients', function (): void {
        [$user1, $therapist1] = apptPageMakeTherapist();
        [, $therapist2] = apptPageMakeTherapist();

        $mine = apptPageMakePatient($therapist1);
        $mine->user->update(['first_name' => 'SharedToolbar', 'last_name' => 'Name']);

        $foreign = apptPageMakePatient($therapist2);
        $foreign->user->update(['first_name' => 'SharedToolbar', 'last_name' => 'Name']);

        actingAs($user1);

        $component = Livewire::test(Appointments::class)
            ->set('toolbarPatientSearch', 'sharedtoolbar');

        $ids = collect($component->get('toolbarPatientResults'))->pluck('id')->all();

        expect($ids)->toContain($mine->id);
        expect($ids)->not->toContain($foreign->id);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Week range appointments — FullCalendar getCalendarEvents window
//
// Regression cover for appointments booked mid-week appearing in the feed
// for the Sunday–Saturday window (exclusive end = next Sunday).
// ═════════════════════════════════════════════════════════════════════════════

describe('week view appointments', function () {

    it('appointment booked on Tuesday appears in week calendar events', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Tuesday May 26, 2026 — inside the Sun May 24 → Sat May 30 week.
        $appt = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '10:00:00']);

        actingAs($user);

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($events)->toHaveCount(1);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($appt->id);
        expect($events[0]['start'])->toContain('2026-05-26T10:00');
    });

    it('appointment booked via CreateAppointmentAction appears in week calendar events', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        actingAs($user);

        $created = app(CreateAppointmentAction::class)->execute(
            new \App\Domains\Appointments\DTO\CreateAppointmentData(
                therapistId: $therapist->user_id,
                patientId: $patient->id,
                guestPatientName: null,
                date: '2026-05-28', // Thursday — inside the target week
                time: '11:30:00',
                duration: 45,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
            ),
        );

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($ids)->toContain($created->id);
    });

    it('week window uses Sunday–Saturday inclusive boundaries', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $sun = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-24', 'time' => '09:00:00']);
        $sat = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-30', 'time' => '09:00:00']);
        $prevSat = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-23', 'time' => '09:00:00']);
        $nextSun = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-31', 'time' => '09:00:00']);

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($ids)->toContain($sun->id, $sat->id)
            ->and($ids)->not->toContain($prevSat->id, $nextSun->id)
            ->and($ids)->toHaveCount(2);
    });

    it('week window includes an appointment on every day of the target week', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $dates = [
            '2026-05-24', '2026-05-25', '2026-05-26', '2026-05-27',
            '2026-05-28', '2026-05-29', '2026-05-30',
        ];
        $created = [];
        foreach ($dates as $date) {
            $created[] = apptPageMakeAppt($therapist, $patient, ['date' => $date, 'time' => '09:00:00']);
        }

        actingAs($user);

        $ids = apptPageCalendarEventIds(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        foreach ($created as $appt) {
            expect($ids)->toContain($appt->id);
        }
        expect($ids)->toHaveCount(7);
    });

    it('getCalendarEvents returns appointments created via CreateAppointmentAction', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        actingAs($user);

        $created = app(CreateAppointmentAction::class)->execute(
            new \App\Domains\Appointments\DTO\CreateAppointmentData(
                therapistId: $therapist->user_id,
                patientId: $patient->id,
                guestPatientName: null,
                date: '2026-05-29', // Friday
                time: '10:30:00',
                duration: 60,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
            ),
        );

        $events = apptPageCalendarEvents(
            Livewire::test(Appointments::class)->instance(),
            '2026-05-24',
            '2026-05-31',
        );

        expect($events)->toHaveCount(1);
        expect($events[0]['extendedProps']['appointment_id'])->toBe($created->id);
        expect($events[0]['start'])->toContain('2026-05-29T10:30');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Week schedule PDF export
// ═════════════════════════════════════════════════════════════════════════════

describe('exportWeekSchedule', function () {

    it('queues a week schedule PDF export via the export route', function (): void {
        Queue::fake();

        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-29', 'time' => '14:00:00']);

        actingAs($user);

        $this->post('/physio-dashboard/exports/appointments/week', [
            'year' => 2026,
            'month' => 5,
            'day' => 25,
        ])
            ->assertRedirect();

        Queue::assertPushed(GeneratePhysioExportJob::class);
    });

    it('groups appointments under the correct day inside the rendered PDF view', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-25',  // Mon — week start is Sun May 24
            'time' => '09:00:00',
            'notes' => 'Bring X-ray',
        ]);

        actingAs($user);

        // Render the print blade directly with the same payload the
        // exporter builds so we can string-match without invoking dompdf.
        $weekStart = \Carbon\Carbon::parse('2026-05-24');

        $byDate = collect([apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-25',
            'time' => '11:00:00',
        ])])->groupBy(fn ($a) => $a->date->format('Y-m-d'));

        // Direct view assertion — guarantees the print template's columns
        // and per-day grouping render correctly without relying on dompdf.
        $appts = \App\Domains\Appointments\Models\AppointmentSchedule::query()
            ->with(['patient.user:id,first_name,last_name', 'injury:id,title'])
            ->where('therapist_id', $therapist->user_id)
            ->get();

        $byDate = $appts->groupBy(fn ($a) => $a->date->format('Y-m-d'));
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');
            $days[] = [
                'label' => $d->format('l, M d Y'),
                'date' => $ds,
                'appointments' => $byDate->get($ds, collect())->sortBy('time')->values()->all(),
            ];
        }

        $html = view('filament.physio.appointments.week-print', [
            'days' => $days,
            'therapistName' => 'Test Therapist',
            'weekLabel' => 'May 24 – May 30, 2026',
        ])->render();

        expect($html)->toContain('Weekly Schedule');
        expect($html)->toContain('Test Therapist');
        expect($html)->toContain('May 24 – May 30, 2026');
        expect($html)->toContain('Aurelia');
        expect($html)->toContain('Bring X-ray');
        // Empty days fall back to the placeholder text.
        expect($html)->toContain('No appointments scheduled');
        // DomPDF cannot fetch remote CSS — styles must be inlined.
        expect($html)->toContain('<style>');
        expect($html)->toContain('status-badge');
        expect($html)->toContain('border-collapse: collapse');
    });
});

describe('exportMonthSchedule', function () {

    it('queues a month schedule PDF export via the export route', function (): void {
        Queue::fake();

        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-03', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-28', 'time' => '14:00:00']);

        actingAs($user);

        $this->post('/physio-dashboard/exports/appointments/month', [
            'year' => 2026,
            'month' => 5,
        ])
            ->assertRedirect();

        Queue::assertPushed(GeneratePhysioExportJob::class);
    });

    it('groups appointments under the correct day inside the month PDF view', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-12',
            'time' => '09:00:00',
            'notes' => 'Monthly review',
        ]);

        actingAs($user);

        $monthStart = \Carbon\Carbon::parse('2026-05-01');
        $appts = \App\Domains\Appointments\Models\AppointmentSchedule::query()
            ->with(['patient.user:id,first_name,last_name', 'injury:id,title'])
            ->where('therapist_id', $therapist->user_id)
            ->get();

        $byDate = $appts->groupBy(fn ($a) => $a->date->format('Y-m-d'));
        $days = [];
        for ($i = 0; $i < 31; $i++) {
            $d = $monthStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');
            $days[] = [
                'label' => $d->format('l, M d Y'),
                'date' => $ds,
                'appointments' => $byDate->get($ds, collect())->sortBy('time')->values()->all(),
            ];
        }

        $html = view('filament.physio.appointments.month-print', [
            'days' => $days,
            'therapistName' => 'Test Therapist',
            'monthLabel' => 'May 2026',
        ])->render();

        expect($html)->toContain('Monthly Schedule');
        expect($html)->toContain('Test Therapist');
        expect($html)->toContain('May 2026');
        expect($html)->toContain('Aurelia');
        expect($html)->toContain('Monthly review');
        expect($html)->toContain('No appointments scheduled');
        expect($html)->toContain('<style>');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Clinical context helpers — getDetailContext
// Powers the detail modal's "where did we leave off" surface.
// Visit ordinals are covered by AppointmentRepository::visitNumberFor unit tests.
// ═════════════════════════════════════════════════════════════════════════════

describe('getDetailContext', function () {

    it('returns sentinel zeros when no detail modal is open', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class);
        $ctx = $component->instance()->getDetailContext();

        expect($ctx)->toBe(['lastSession' => null, 'visitNumber' => 0]);
    });

    it('returns the visit number and last session for an open appointment', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Two prior appointments + the one we'll open → ordinal 3.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-17']);
        $current = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25']);

        // Two recorded sessions — the most recent one (May 22) is what
        // the detail modal must surface as "where we left off".
        $injury = Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $therapist->user_id,
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapist->user_id,
            'session_date' => '2026-05-15',
            'pain_level_before' => 6,
            'pain_level_after' => 4,
        ]);
        $latestSession = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapist->user_id,
            'session_date' => '2026-05-22',
            'pain_level_before' => 5,
            'pain_level_after' => 2,
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->call('openDetail', $current->id);

        $ctx = $component->instance()->getDetailContext();

        expect($ctx['visitNumber'])->toBe(3);
        expect($ctx['lastSession'])->not->toBeNull();
        expect($ctx['lastSession']->id)->toBe($latestSession->id);
        expect($ctx['lastSession']->pain_level_before)->toBe(5);
        expect($ctx['lastSession']->pain_level_after)->toBe(2);
    });

    it('returns a null lastSession when the patient has no recorded sessions', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $appt = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->call('openDetail', $appt->id);

        $ctx = $component->instance()->getDetailContext();

        expect($ctx['lastSession'])->toBeNull();
        // Visit number still computes — the patient is on their first visit.
        expect($ctx['visitNumber'])->toBe(1);
    });

    it('does not leak another patient\'s sessions into the detail context', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $alice = apptPageMakePatient($therapist);
        $bob = apptPageMakePatient($therapist);

        // Bob has a session — Alice does not. Opening Alice's appointment
        // must not return Bob's session as Alice's "last session".
        $bobInjury = Injury::factory()->create([
            'user_id' => $bob->user_id,
            'therapist_id' => $therapist->user_id,
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $bobInjury->id,
            'therapist_id' => $therapist->user_id,
            'session_date' => '2026-05-22',
        ]);

        $aliceAppt = apptPageMakeAppt($therapist, $alice, ['date' => '2026-05-25']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->call('openDetail', $aliceAppt->id);

        $ctx = $component->instance()->getDetailContext();

        expect($ctx['lastSession'])->toBeNull();
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// FullCalendar event feed + drag/resize Livewire handlers
// ═════════════════════════════════════════════════════════════════════════════

describe('calendar events', function (): void {

    it('emits an explicit end time for sub-hour appointments', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '08:00:00',
            'duration' => 45,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);

        expect($event)->not->toBeNull()
            ->and($event)->not->toHaveKey('duration')
            ->and($event)->not->toHaveKey('color')
            ->and($event['classNames'])->toContain('appt-fc-event')
            ->and($event['classNames'])->toContain('appt-fc-event--scheduled')
            ->and($event['end'])->toContain('08:45')
            ->and($event['start'])->toContain('08:00')
            ->and($event['extendedProps']['duration_minutes'])->toBe(45)
            ->and($event['extendedProps']['continues_next_day'])->toBeFalse();
    });

    it('embeds edit fields on the calendar detail payload so the form can open without a round-trip', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '14:30:00',
            'duration' => 45,
            'notes' => 'bring x-ray',
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);
        $detail = $event['extendedProps']['detail'] ?? null;

        expect($detail)->toBeArray()
            ->and(EncryptedId::decode($detail['editId']))->toBe((int) $appt->id)
            ->and($detail['patientId'])->toBe((int) $patient->id)
            ->and($detail['date'])->toBe('2026-07-05')
            ->and($detail['timeHour'])->toBe('2')
            ->and($detail['timeMinute'])->toBe('30')
            ->and($detail['timePeriod'])->toBe('PM')
            ->and($detail['durationMinutes'])->toBe(45)
            ->and($detail['type'])->toBe(AppointmentType::FollowUp->value)
            ->and($detail['notes'])->toBe('bring x-ray');
    });

    it('clamps calendar end to same day for late-night appointments', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '23:55:00',
            'duration' => 60,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);

        expect($event)->not->toBeNull()
            ->and($event['start'])->toContain('23:55')
            ->and($event['end'])->toContain('2026-07-05')
            ->and($event['extendedProps']['duration_minutes'])->toBe(60)
            ->and($event['extendedProps']['continues_next_day'])->toBeTrue()
            ->and($event['classNames'])->toContain('appt-fc-event--continues-next-day');
    });

    it('formats long appointments with explicit end time', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '14:00:00',
            'duration' => 90,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);

        expect($event['end'])->toContain('15:30')
            ->and($event['extendedProps']['duration_minutes'])->toBe(90);
    });

    it('carries a clinic location className and extendedProp', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);

        expect($event['classNames'])->toContain('appt-loc-fc-event--clinic')
            ->and($event['extendedProps']['location_type'])->toBe('clinic');
    });

    it('carries a private location className and extendedProp', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '09:00:00',
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        actingAs($user);

        $events = Livewire::test(Appointments::class)
            ->instance()
            ->getCalendarEvents('2026-07-01', '2026-07-31');

        $event = collect($events)->firstWhere('extendedProps.appointment_id', $appt->id);

        expect($event['classNames'])->toContain('appt-loc-fc-event--private')
            ->and($event['extendedProps']['location_type'])->toBe('private');
    });
});

describe('calendar drag and resize', function (): void {

    it('reschedules a scheduled appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-05', '12:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect(substr((string) $appt->time, 0, 5))->toBe('12:00')
            ->and($appt->duration)->toBe(45);
    });

    it('keeps the captured timezone when dragging or resizing an appointment', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $therapist->update(['timezone' => 'Europe/London']);
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'timezone' => 'America/Toronto',
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-06', '12:00')
            ->assertReturned(true);

        expect($appt->fresh()->timezone)->toBe('America/Toronto');

        Livewire::test(Appointments::class)
            ->call('resizeFromCalendar', $appt->id, '2026-07-06', '12:00', 90)
            ->assertReturned(true);

        $fresh = $appt->fresh();
        expect($fresh->timezone)->toBe('America/Toronto')
            ->and($fresh->date->format('Y-m-d'))->toBe('2026-07-06')
            ->and(substr((string) $fresh->time, 0, 5))->toBe('12:00')
            ->and($fresh->duration)->toBe(90);
    });

    it('reschedules a completed appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '11:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Completed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-05', '12:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect(substr((string) $appt->time, 0, 5))->toBe('12:00');
    });

    it('reschedules a missed appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '11:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Missed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-06', '12:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->date->format('Y-m-d'))->toBe('2026-07-06')
            ->and($appt->status)->toBe(AppointmentStatus::Missed);
    });

    it('reschedules a cancelled appointment via rescheduleFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '11:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-07-06', '12:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->date->format('Y-m-d'))->toBe('2026-07-06')
            ->and($appt->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('allows dragging a completed appointment to a past date', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-10',
            'time' => '11:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Completed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-05-20', '09:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->date->format('Y-m-d'))->toBe('2026-05-20')
            ->and(substr((string) $appt->time, 0, 5))->toBe('09:00')
            ->and($appt->status)->toBe(AppointmentStatus::Completed);
    });

    it('allows dragging a scheduled appointment to a future date', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-12-15', '14:30')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->date->format('Y-m-d'))->toBe('2026-12-15')
            ->and(substr((string) $appt->time, 0, 5))->toBe('14:30')
            ->and($appt->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('allows dragging a missed appointment to a future date while preserving status', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-06-01',
            'time' => '09:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Missed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $appt->id, '2026-12-20', '10:00')
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->date->format('Y-m-d'))->toBe('2026-12-20')
            ->and($appt->status)->toBe(AppointmentStatus::Missed);
    });

    it('updates duration via resizeFromCalendar', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05',
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('resizeFromCalendar', $appt->id, '2026-07-05', '10:00', 60)
            ->assertReturned(true)
            ->assertNotified();

        $appt->refresh();
        expect($appt->duration)->toBe(60);
    });
});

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

});


// ═════════════════════════════════════════════════════════════════════════════
// Clinical context helpers — getDetailContext
// Powers the detail modal's "where did we leave off" surface.
// Visit ordinals are covered by AppointmentRepository::visitNumberFor unit tests.
// ═════════════════════════════════════════════════════════════════════════════

describe('getDetailContext', function () {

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

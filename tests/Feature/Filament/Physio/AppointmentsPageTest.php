<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CancelAppointmentAction;
use App\Domains\Appointments\Actions\CompleteAppointmentAction;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\DeleteAppointmentAction;
use App\Domains\Appointments\Actions\MarkNoShowAction;
use App\Domains\Appointments\Actions\RescheduleAppointmentAction;
use App\Domains\Appointments\Actions\RescheduleToScheduledAction;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Appointments;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery\MockInterface;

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
 * Week view now returns positioned blocks via getWeekColumnsWithPositions().
 *
 * @return list<AppointmentSchedule>
 */
function apptPageWeekDayAppointments(Appointments $page, string $date): array
{
    $col = collect($page->getWeekColumnsWithPositions())->firstWhere('date', $date);

    if ($col === null) {
        return [];
    }

    return array_map(
        static fn (array $item): AppointmentSchedule => $item['appointment'],
        $col['positioned'] ?? [],
    );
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
// Calendar data — wired through the repository
// ═════════════════════════════════════════════════════════════════════════════

describe('month grid', function () {

    it('returns 42 cells for a typical month', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5);

        $grid = $component->instance()->getMonthGrid();
        expect($grid)->toHaveCount(42);
    });

    it('marks the current calendar date as today', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5);

        $grid = $component->instance()->getMonthGrid();
        $todayCel = collect($grid)->firstWhere('date', '2026-05-27');

        expect($todayCel)->not->toBeNull();
        expect($todayCel['isToday'])->toBeTrue();
    });

    it('groups appointment counts per (date, status) only for this therapist', function (): void {
        [$user1, $therapist1] = apptPageMakeTherapist();
        [, $therapist2] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist1);
        $p2 = apptPageMakePatient($therapist2);

        apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-10', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-10', 'time' => '10:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        // Belongs to a different therapist — must not leak into the grid.
        apptPageMakeAppt($therapist2, $p2, ['date' => '2026-05-10', 'time' => '11:00:00', 'status' => AppointmentStatus::Scheduled->value]);

        actingAs($user1);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5);

        $grid = $component->instance()->getMonthGrid();
        $may10 = collect($grid)->firstWhere('date', '2026-05-10');
        $totals = (int) collect($may10['appointments'])->sum('total');

        expect($totals)->toBe(2);
    });
});

describe('week columns', function () {

    it('returns 7 columns for the current week view', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $cols = $component->instance()->getWeekColumnsWithPositions();
        expect($cols)->toHaveCount(7);
    });

    it('returns this therapist appointments per day with eager-loaded patient + injury', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '11:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $may26Appts = apptPageWeekDayAppointments($component->instance(), '2026-05-26');

        expect($may26Appts)->toHaveCount(2);
        expect($may26Appts[0]->patient->user->first_name)->not->toBeEmpty();
    });

    // Week view now renders every overlapping appointment (positioned side-by-side)
    // instead of hiding extras behind a +N overflow badge.

    it('getWeekColumnsWithPositions exposes every appointment per column', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '10:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '11:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $cols = $component->instance()->getWeekColumnsWithPositions();
        expect($cols)->toHaveCount(7);

        expect(apptPageWeekDayAppointments($component->instance(), '2026-05-26'))->toHaveCount(3);
        expect(apptPageWeekDayAppointments($component->instance(), '2026-05-27'))->toHaveCount(1);
        expect(apptPageWeekDayAppointments($component->instance(), '2026-05-28'))->toHaveCount(0);
    });
});

describe('day appointments', function () {

    it('returns appointments for the selected day sorted by time', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(2);
        expect((string) $appts[0]->time)->toStartWith('09:');
        expect((string) $appts[1]->time)->toStartWith('11:');
    });

    it('returns empty for a day with no appointments', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 15);

        expect($component->instance()->getDayAppointments())->toBeEmpty();
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Therapist isolation — every read query is scoped
// ═════════════════════════════════════════════════════════════════════════════

it('hides another therapist appointments from the month grid, week columns, and day view', function (): void {
    [$user1, $therapist1] = apptPageMakeTherapist();
    [, $therapist2] = apptPageMakeTherapist();

    $p1 = apptPageMakePatient($therapist1);
    $p2 = apptPageMakePatient($therapist2);

    apptPageMakeAppt($therapist1, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
    apptPageMakeAppt($therapist2, $p2, ['date' => '2026-05-27', 'time' => '09:00:00']);

    actingAs($user1);

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 27);

    // Month grid — totals must include only therapist1's row
    $grid = $component->instance()->getMonthGrid();
    $may27 = collect($grid)->firstWhere('date', '2026-05-27');
    expect((int) collect($may27['appointments'])->sum('total'))->toBe(1);

    // Week columns — therapist1 only
    expect(apptPageWeekDayAppointments($component->instance(), '2026-05-27'))->toHaveCount(1);

    // Day view — therapist1 only
    $day = $component->instance()->getDayAppointments();
    expect($day)->toHaveCount(1);
});

// ═════════════════════════════════════════════════════════════════════════════
// Slide-over
// ═════════════════════════════════════════════════════════════════════════════

it('opens the slide-over with reset patient fields', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('selectedPatientId', 42)
        ->set('newNotes', 'leftover')
        ->call('openSlideover')
        ->assertSet('showSlideover', true)
        ->assertSet('selectedPatientId', 0)
        ->assertSet('editingInjuryId', 0)
        ->assertSet('newNotes', '')
        ->assertSet('isEditing', false)
        ->assertSet('editingApptId', '')
        ->assertSet('editingPatientName', '');
});

it('closes the slide-over and clears edit mode flags', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('showSlideover', true)
        ->call('closeSlideover')
        ->assertSet('showSlideover', false)
        ->assertSet('isEditing', false)
        ->assertSet('editingApptId', '')
        ->assertSet('editingPatientName', '');
});

// ═════════════════════════════════════════════════════════════════════════════
// Save / status transitions / delete — wired to Actions
// ═════════════════════════════════════════════════════════════════════════════

it('rejects saveAppointment with no patient selected or name entered', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', 0)
        ->set('newPatient', '')
        ->call('saveAppointment')
        ->assertHasErrors(['newPatient']);
});

it('aborts 403 when saveAppointment receives another therapist patient id', function (): void {
    [$user1] = apptPageMakeTherapist();
    [, $therapist2] = apptPageMakeTherapist();
    $foreignPatient = apptPageMakePatient($therapist2);

    // CreateAppointmentAction must never be reached — the guard fires first.
    $this->mock(
        CreateAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
    );

    actingAs($user1);

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', $foreignPatient->id)
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::Initial->value)
        ->call('saveAppointment')
        ->assertNotified(
            Notification::make()
                ->title('Patient not found.')
                ->danger()
        );
});

it('saveAppointment calls CreateAppointmentAction with a CreateAppointmentData DTO', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    actingAs($user);

    $this->mock(
        CreateAppointmentAction::class,
        function (MockInterface $mock) use ($therapist, $patient): void {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(function ($data) use ($therapist, $patient): bool {
                    return $data instanceof \App\Domains\Appointments\DTO\CreateAppointmentData
                        && $data->therapistId === $therapist->user_id
                        && $data->patientId === $patient->id
                        && $data->guestPatientName === null
                        && $data->date === '2026-06-10'
                        && $data->time === '14:00:00'
                        && $data->duration === 45
                        && $data->type === AppointmentType::Initial
                        && $data->injuryId === null
                        && $data->notes === 'first session';
                });
        },
    );

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', $patient->id)
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::Initial->value)
        ->set('newNotes', '  first session  ')
        ->call('saveAppointment')
        ->assertSet('showSlideover', false)
        ->assertNotified();
});

it('saveAppointment accepts a typed walk-in name without selecting a profile', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    actingAs($user);

    $this->mock(
        CreateAppointmentAction::class,
        function (MockInterface $mock) use ($therapist): void {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(function ($data) use ($therapist): bool {
                    return $data instanceof \App\Domains\Appointments\DTO\CreateAppointmentData
                        && $data->therapistId === $therapist->user_id
                        && $data->patientId === null
                        && $data->guestPatientName === 'Walk-In Sam'
                        && $data->date === '2026-06-10'
                        && $data->time === '14:00:00'
                        && $data->duration === 50;
                });
        },
    );

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', 0)
        ->set('newPatient', 'Walk-In Sam')
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '50')
        ->set('newType', AppointmentType::Initial->value)
        ->call('saveAppointment')
        ->assertSet('showSlideover', false)
        ->assertNotified();
});

it('saveAppointment auto-links when typed name exactly matches one owned patient without picker click', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0, 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);
    Queue::fake();

    [$user, $therapist] = apptPageMakeTherapist();
    assignTherapistBasicAutomationPlan($user);
    $patient = apptPageMakePatient($therapist);
    $patient->user->update([
        'first_name' => 'Hsen',
        'middle_name' => null,
        'last_name' => 'Najdi',
    ]);
    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', 0)
        ->set('newPatient', 'hsen najdi')
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::FollowUp->value)
        ->call('saveAppointment')
        ->assertSet('showSlideover', false)
        ->assertNotified();

    $appointment = AppointmentSchedule::query()->latest('id')->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->patient_id)->toBe($patient->id)
        ->and($appointment->guest_patient_name)->toBeNull()
        ->and($appointment->reminder_job_id)->not->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id;
    });

    Carbon::setTestNow();
});

it('saveAppointmentFromClient auto-links an exact owned name without a picker click and arms the reminder', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0, 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);
    Queue::fake();

    [$user, $therapist] = apptPageMakeTherapist();
    assignTherapistBasicAutomationPlan($user);
    $patient = apptPageMakePatient($therapist);
    $patient->user->update([
        'first_name' => 'Hsen',
        'middle_name' => null,
        'last_name' => 'Najdi',
    ]);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('saveAppointmentFromClient', [
            'newDate' => '2026-06-10',
            'newTimeHour' => '2',
            'newTimeMinute' => '00',
            'newTimePeriod' => 'PM',
            'newDuration' => '45',
            'newType' => AppointmentType::FollowUp->value,
            'newLocationType' => AppointmentLocationType::Clinic->value,
            'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
            'newNotes' => '',
            'newPatient' => 'hsen najdi',
            'selectedPatientId' => 0,
            'selectedPatientLabel' => '',
            'injuryId' => 0,
            'originalPatientId' => 0,
        ])
        ->assertNotified();

    $appointment = AppointmentSchedule::query()->latest('id')->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->patient_id)->toBe($patient->id)
        ->and($appointment->guest_patient_name)->toBeNull()
        ->and($appointment->reminder_job_id)->not->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id;
    });

    Carbon::setTestNow();
});

it('saveAppointment rejects ambiguous typed names shared by multiple owned patients', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    actingAs($user);

    $firstUser = User::factory()->patient()->create([
        'first_name' => 'Sam',
        'middle_name' => null,
        'last_name' => 'Lee',
    ]);
    $secondUser = User::factory()->patient()->create([
        'first_name' => 'Sam',
        'middle_name' => null,
        'last_name' => 'Lee',
    ]);

    Patient::factory()->create([
        'user_id' => $firstUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
    Patient::factory()->create([
        'user_id' => $secondUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $this->mock(
        CreateAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
    );

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', 0)
        ->set('newPatient', 'Sam Lee')
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::FollowUp->value)
        ->call('saveAppointment')
        ->assertHasErrors(['newPatient']);
});

it('saveAppointmentFromClient rejects an ambiguous typed name instead of saving a guest', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    actingAs($user);

    $firstUser = User::factory()->patient()->create([
        'first_name' => 'Sam',
        'middle_name' => null,
        'last_name' => 'Lee',
    ]);
    $secondUser = User::factory()->patient()->create([
        'first_name' => 'Sam',
        'middle_name' => null,
        'last_name' => 'Lee',
    ]);

    Patient::factory()->create([
        'user_id' => $firstUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
    Patient::factory()->create([
        'user_id' => $secondUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $this->mock(
        CreateAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
    );

    Livewire::test(Appointments::class)
        ->call('saveAppointmentFromClient', [
            'newDate' => '2026-06-10',
            'newTimeHour' => '2',
            'newTimeMinute' => '00',
            'newTimePeriod' => 'PM',
            'newDuration' => '45',
            'newType' => AppointmentType::FollowUp->value,
            'newLocationType' => AppointmentLocationType::Clinic->value,
            'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
            'newNotes' => '',
            'newPatient' => 'Sam Lee',
            'selectedPatientId' => 0,
            'selectedPatientLabel' => '',
            'injuryId' => 0,
            'originalPatientId' => 0,
        ])
        ->assertHasErrors(['newPatient']);

    expect(AppointmentSchedule::query()->count())->toBe(0);
});

it('saveAppointmentFromClient still saves a genuine walk-in when the typed name matches nobody', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('saveAppointmentFromClient', [
            'newDate' => '2026-06-10',
            'newTimeHour' => '2',
            'newTimeMinute' => '00',
            'newTimePeriod' => 'PM',
            'newDuration' => '50',
            'newType' => AppointmentType::Initial->value,
            'newLocationType' => AppointmentLocationType::Clinic->value,
            'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
            'newNotes' => '',
            'newPatient' => 'Walk-In Sam',
            'selectedPatientId' => 0,
            'selectedPatientLabel' => '',
            'injuryId' => 0,
            'originalPatientId' => 0,
        ])
        ->assertNotified();

    $appointment = AppointmentSchedule::query()->latest('id')->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->patient_id)->toBeNull()
        ->and($appointment->guest_patient_name)->toBe('Walk-In Sam');
});

describe('location_type', function (): void {

    it('defaults newLocationType to clinic when opening the slide-over', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->assertSet('newLocationType', AppointmentLocationType::Clinic->value);
    });

    it('persists location_type clinic by default on create', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment')
            ->assertNotified();

        $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
        expect($appt->location_type)->toBe(AppointmentLocationType::Clinic);
    });

    it('persists an explicit private selection on create', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Private->value)
            ->call('saveAppointment')
            ->assertNotified();

        $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
        expect($appt->location_type)->toBe(AppointmentLocationType::Private);
    });

    it('saveAppointment calls CreateAppointmentAction with the selected locationType', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(fn ($data): bool => $data->locationType === AppointmentLocationType::Private);
            },
        );

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Private->value)
            ->call('saveAppointment')
            ->assertNotified();
    });

    it('rejects an invalid newLocationType value', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', 'not-a-real-option')
            ->call('saveAppointment')
            ->assertHasErrors(['newLocationType']);
    });

    it('openEdit prefills newLocationType from the existing appointment', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Private->value,
        ]);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSet('newLocationType', AppointmentLocationType::Private->value);
    });

    it('updates location_type when saving an edit', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->set('newDate', '2026-07-01')
            ->set('newTimeHour', '11')
            ->set('newTimeMinute', '30')
            ->set('newTimePeriod', 'AM')
            ->set('newDuration', '90')
            ->set('newType', AppointmentType::ReAssessment->value)
            ->set('newLocationType', AppointmentLocationType::Private->value)
            ->call('saveAppointment')
            ->assertNotified();

        expect($appt->fresh()->location_type)->toBe(AppointmentLocationType::Private);
    });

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

describe('clinic location selection by plan', function (): void {
    it('allows starter-plan therapists to book clinic appointments without a saved location', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-starter-'.uniqid().'@theralink.test',
        ]);
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::starterFeatures());
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', '')
            ->call('saveAppointment')
            ->assertNotified()
            ->assertHasNoErrors();

        $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->first();

        expect($appt)->not->toBeNull()
            ->and($appt->location_type)->toBe(AppointmentLocationType::Clinic)
            ->and($appt->therapist_location_id)->toBeNull();
    });

    it('requires basic-plan therapists to pick a clinic location before booking clinic appointments', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-basic-'.uniqid().'@theralink.test',
        ]);
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = apptPageMakePatient($therapist);
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', '')
            ->call('saveAppointment')
            ->assertHasErrors(['newTherapistLocationId']);

        expect(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
    });
});

describe('soft-deleted therapist_location validation', function (): void {

    it('rejects a clinic appointment whose newTherapistLocationId points at a soft-deleted location', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Two active locations so saveAppointment() skips the single-location
        // auto-fill and keeps the client-supplied id; a third gets trashed.
        $therapist->locations()->create(['name' => 'North Clinic', 'is_default' => true]);
        $therapist->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
        $trashed = $therapist->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
        $trashed->delete();

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', (string) $trashed->id)
            ->call('saveAppointment')
            ->assertHasErrors(['newTherapistLocationId']);

        expect(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
    });

    it('accepts a clinic appointment against an active location when another is soft-deleted', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $active = $therapist->locations()->create(['name' => 'North Clinic', 'is_default' => true]);
        $therapist->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
        $trashed = $therapist->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
        $trashed->delete();

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', (string) $active->id)
            ->call('saveAppointment')
            ->assertHasNoErrors();

        $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
        expect($appt->therapist_location_id)->toBe($active->id);
    });
});

it('completeAppointment calls CompleteAppointmentAction with the therapist id', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    $this->mock(
        CompleteAppointmentAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')->once()->with($appt->id, $therapist->user_id);
        },
    );

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('completeAppointment', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();
});

it('cancelAppointment calls CancelAppointmentAction with the therapist id', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    $this->mock(
        CancelAppointmentAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')->once()->with($appt->id, $therapist->user_id);
        },
    );

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('cancelAppointment', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();
});

it('markNoShow calls MarkNoShowAction with the therapist id', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    $this->mock(
        MarkNoShowAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')->once()->with($appt->id, $therapist->user_id);
        },
    );

    Livewire::test(Appointments::class)
        ->call('markNoShow', $appt->id)
        ->assertNotified();
});

it('rescheduleToActive calls RescheduleToScheduledAction with the therapist id', function (): void {
    // Round 2 reversibility path: a Completed/Cancelled/Missed row gets
    // pulled back to Scheduled. The Livewire component delegates to the
    // RescheduleToScheduledAction; the mock verifies the (id, therapistId)
    // contract and that the success notification fires.
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'status' => AppointmentStatus::Completed->value,
        'date' => '2026-05-28',
    ]);

    actingAs($user);

    $this->mock(
        RescheduleToScheduledAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')->once()->with($appt->id, $therapist->user_id);
        },
    );

    Livewire::test(Appointments::class)
        ->set('detailApptId', $appt->id)
        ->set('showDetail', true)
        ->call('rescheduleToActive', $appt->id)
        ->assertSet('showDetail', false)
        ->assertNotified();
});

it('rescheduleToActive surfaces service exceptions as an error notification', function (): void {
    // Even though the enum allows it, a guard somewhere upstream could
    // still reject the call. The Livewire wrapper must translate the
    // thrown message into the user-facing notify channel rather than
    // letting the exception escape and 500 the request cycle.
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient, [
        'date' => '2026-05-28',
    ]);

    actingAs($user);

    $this->mock(
        RescheduleToScheduledAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')
                ->once()
                ->with($appt->id, $therapist->user_id)
                ->andThrow(new \App\Domains\Appointments\Exceptions\InvalidStatusTransitionException(
                    'Cannot transition appointment from scheduled to scheduled.'
                ));
        },
    );

    Livewire::test(Appointments::class)
        ->call('rescheduleToActive', $appt->id)
        ->assertNotified(
            Notification::make()
                ->title('Cannot transition appointment from scheduled to scheduled.')
                ->danger()
        );
});

it('deleteAppointment calls DeleteAppointmentAction with the therapist id', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    $this->mock(
        DeleteAppointmentAction::class,
        function (MockInterface $mock) use ($appt, $therapist): void {
            $mock->shouldReceive('execute')->once()->with($appt->id, $therapist->user_id);
        },
    );

    Livewire::test(Appointments::class)
        ->call('deleteAppointment', $appt->id)
        ->assertNotified();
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

// ═════════════════════════════════════════════════════════════════════════════
// Patient live search in the slide-over
// ═════════════════════════════════════════════════════════════════════════════
// The legacy `getPatientSuggestions()` (returned-everyone) and
// `getCaseOptions()` (case dropdown) methods were removed when the slide-over
// switched to a typeahead and the case field was dropped from the UI. Their
// tests are replaced below by the live-search coverage that exercises the
// repository-backed flow end-to-end.

it('openPatientPicker loads this therapist patients for the create dropdown', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();

    $match = apptPageMakePatient($therapist);
    $match->user->update([
        'first_name' => 'Aurelia',
        'middle_name' => null,
        'last_name' => 'Hawthorne',
        'phone' => '+1-555-0142',
    ]);
    $match->user->refresh();

    $noise = apptPageMakePatient($therapist);
    $noise->user->update(['first_name' => 'Roland', 'last_name' => 'Smith']);

    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->call('openPatientPicker');

    $results = $component->get('patientPickerOptions');
    $ids = collect($results)->pluck('id')->all();

    expect($ids)->toContain($match->id)
        ->and($ids)->toContain($noise->id);

    $aurelia = collect($results)->firstWhere('id', $match->id);
    expect($aurelia['name'])->toBe(apptPagePatientDisplayName($match->user))
        ->and($aurelia['phone'])->toBe('+1-555-0142');
});

it('openPatientPicker never returns another therapist patients', function (): void {
    [$user1, $therapist1] = apptPageMakeTherapist();
    [, $therapist2] = apptPageMakeTherapist();

    $mine = apptPageMakePatient($therapist1);
    $mine->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

    $foreign = apptPageMakePatient($therapist2);
    $foreign->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

    actingAs($user1);

    $ids = collect(
        Livewire::test(Appointments::class)
            ->call('openPatientPicker')
            ->get('patientPickerOptions')
    )->pluck('id')->all();

    expect($ids)->toContain($mine->id);
    expect($ids)->not->toContain($foreign->id);
});

it('openPatientPicker is idempotent and does not clear a loaded list', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    apptPageMakePatient($therapist);

    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->call('openPatientPicker');

    $first = $component->get('patientPickerOptions');

    $component->call('openPatientPicker');

    expect($component->get('patientPickerOptions'))->toBe($first);
});

it('openPatientPicker returns the picker rows for Alpine to copy locally', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);

    actingAs($user);

    $returned = Livewire::test(Appointments::class)
        ->instance()
        ->openPatientPicker();

    expect($returned)->toBeArray()
        ->and(collect($returned)->pluck('id')->all())->toContain($patient->id);
});

it('updatedNewPatient clears selection when the typed name diverges', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('selectPatient', $patient->id, 'Aurelia Hawthorne')
        ->assertSet('selectedPatientId', $patient->id)
        ->set('newPatient', 'Aurelia Haw')
        ->assertSet('selectedPatientId', 0)
        ->assertSet('selectedPatientLabel', '');
});

it('updatedNewPatient clears selection when the field is emptied', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('selectPatient', $patient->id, 'Someone')
        ->set('newPatient', '')
        ->assertSet('selectedPatientId', 0)
        ->assertSet('selectedPatientLabel', '');
});

it('selectPatient sets the id, mirrors the name, and clears the result list', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('newPatient', 'aurelia')
        ->call('selectPatient', $patient->id, 'Aurelia Hawthorne')
        ->assertSet('selectedPatientId', $patient->id)
        ->assertSet('newPatient', 'Aurelia Hawthorne')
        ->assertSet('patientSearchResults', []);
});

it('selectPatient accepts patient names containing quotes and backslashes', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $patient->user->update(['first_name' => "Sean O'Brien", 'last_name' => 'Test\\Name']);

    $displayName = \App\Domains\Users\Presenters\UserNamePresenter::format($patient->user->fresh());

    actingAs($user);

    Livewire::test(Appointments::class)
        ->set('newPatient', "o'brien")
        ->call('selectPatient', $patient->id, $displayName)
        ->assertSet('selectedPatientId', $patient->id)
        ->assertSet('newPatient', $displayName)
        ->assertSet('patientSearchResults', []);
});

it('patientSearchResults resets when the slide-over opens', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openPatientPicker')
        ->set('newPatient', 'aurelia')
        ->call('openSlideover')
        ->assertSet('patientSearchResults', [])
        ->assertSet('patientPickerOptions', [])
        ->assertSet('newPatient', '')
        ->assertSet('selectedPatientId', 0);
});

it('patientSearchResults resets when the slide-over closes', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openPatientPicker')
        ->set('newPatient', 'aurelia')
        ->call('closeSlideover')
        ->assertSet('patientSearchResults', [])
        ->assertSet('patientPickerOptions', [])
        ->assertSet('newPatient', '')
        ->assertSet('selectedPatientId', 0);
});

// Case/injury picker removed from the appointments slide-over (scheduling-only).

// ═════════════════════════════════════════════════════════════════════════════
// Cache invalidation
// ═════════════════════════════════════════════════════════════════════════════

it('invalidates the stat-card cache after a successful save', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    actingAs($user);

    // Seed every stat-card cache with an impossibly high stale value. The
    // DB has zero appointments, so after invalidateCache() runs Livewire's
    // re-render repopulates each key with the fresh count from the repo —
    // never the stale 999. If invalidateCache() did NOT fire, the cache
    // would still hold 999 on the next read.
    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);
    cache()->put(\App\Domains\Appointments\Repositories\AppointmentRepository::thisWeekCountKey((int) $therapist->user_id), 999, 60);

    $this->mock(
        CreateAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', $patient->id)
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::Initial->value)
        ->call('saveAppointment');

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->toBe(0);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->toBe(0);
    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->toBe(0);
    expect(cache()->has(\App\Domains\Appointments\Repositories\AppointmentRepository::thisWeekCountKey((int) $therapist->user_id)))->toBeFalse();
});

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

it('returns the fresh DB count after invalidation, not the stale cached value', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);

    apptPageMakeAppt($therapist, $patient, [
        'date' => '2026-05-27',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    $this->mock(
        CreateAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->set('selectedPatientId', $patient->id)
        ->set('newDate', '2026-06-10')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '00')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::Initial->value)
        ->call('saveAppointment');

    expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->toBe(1);
});

it('clears the stat-card cache after completing an appointment', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);
    actingAs($user);

    cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
    cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);

    $this->mock(
        CompleteAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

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

    $this->mock(
        CancelAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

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

    $this->mock(
        MarkNoShowAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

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

    $this->mock(
        DeleteAppointmentAction::class,
        fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
    );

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
// Positioning helper — pure function, no DB
// ═════════════════════════════════════════════════════════════════════════════

it('calculates the correct top position for 09:00', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:00', 45);

    expect($pos['top'])->toBe(56);
});

it('enforces the minimum block height of 36px', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:00', 15);

    expect($pos['height'])->toBe(36);
});

// ═════════════════════════════════════════════════════════════════════════════
// Static dropdown options
// ═════════════════════════════════════════════════════════════════════════════

it('returns the 4 PRD appointment-type labels', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class);
    expect($component->instance()->getAppointmentTypes())
        ->toBe(['Initial', 'Follow-up', 'Re-assessment', 'Discharge']);
});

it('returns duration min and max bounds', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class);
    expect($component->instance()->getDurationMin())->toBe(1);
    expect($component->instance()->getDurationMax())->toBe(480);
});

it('returns 10 hour slots from 08:00 to 17:00', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    $component = Livewire::test(Appointments::class);
    $slots = $component->instance()->getHourSlots();

    expect($slots)->toHaveCount(10);
    expect($slots[0])->toBe('08:00');
    expect($slots[9])->toBe('17:00');
});

// ═════════════════════════════════════════════════════════════════════════════
// Edit flow — openEdit + saveAppointment in edit mode
// ═════════════════════════════════════════════════════════════════════════════

describe('openEdit', function () {

    it('pre-fills every form field from the appointment row', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-06-10',
            'time' => '14:30:00',
            'duration' => 60,
            'type' => AppointmentType::Initial->value,
            'notes' => 'bring x-ray',
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSet('isEditing', true)
            ->assertSet('showSlideover', true)
            ->assertSet('showDetail', false)
            ->assertSet('detailApptId', 0)
            ->assertSet('newDate', '2026-06-10')
            ->assertSet('newTime', '14:30')
            ->assertSet('newDuration', '60')
            ->assertSet('newType', AppointmentType::Initial->value)
            ->assertSet('editingInjuryId', 0)
            ->assertSet('newNotes', 'bring x-ray');
    });

    it('stores editingApptId as an encrypted string and exposes the patient name', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient);
        $encrypted = EncryptedId::encode($appt->id);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->call('openEdit', $encrypted)
            ->assertSet('editingApptId', $encrypted);

        $name = $component->get('editingPatientName');
        expect($name)->not->toBeEmpty();
        expect($name)->toBe(apptPagePatientDisplayName($patient->user->fresh()));
        expect($component->get('newPatient'))->toBe($name);
        expect($component->get('selectedPatientId'))->toBe((int) $patient->id);
    });

    it('opens a completed appointment for edit (record correction is allowed)', function (): void {
        // Terminal-status guard was intentionally removed: a therapist may
        // need to correct date/time/notes/type/patient on a completed/cancelled/
        // missed row after the fact. Status is never in the update payload.
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $appt = apptPageMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSet('isEditing', true)
            ->assertSet('showSlideover', true);
    });

    it('opens a missed appointment for edit', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $appt = apptPageMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSet('isEditing', true)
            ->assertSet('showSlideover', true);
    });

    it('opens a cancelled appointment for edit', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        $appt = apptPageMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSet('isEditing', true)
            ->assertSet('showSlideover', true);
    });

    it('refuses to open another therapist appointment for edit', function (): void {
        [$user1] = apptPageMakeTherapist();
        [, $therapist2] = apptPageMakeTherapist();
        $foreignPatient = apptPageMakePatient($therapist2);
        $foreignAppt = apptPageMakeAppt($therapist2, $foreignPatient);

        actingAs($user1);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($foreignAppt->id))
            ->assertSet('isEditing', false)
            ->assertSet('showSlideover', false)
            ->assertNotified(
                Notification::make()
                    ->title('Appointment not found.')
                    ->danger()
            );
    });
});

describe('saveAppointment in edit mode', function () {

    it('calls RescheduleAppointmentAction with an UpdateAppointmentData DTO', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient);

        actingAs($user);

        // CreateAppointmentAction must never be called on the edit path.
        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
        );

        $this->mock(
            RescheduleAppointmentAction::class,
            function (MockInterface $mock) use ($appt, $therapist): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(function ($data, int $therapistId) use ($appt, $therapist): bool {
                        return $data instanceof UpdateAppointmentData
                            && $data->appointmentId === $appt->id
                            && $data->date === '2026-07-01'
                            && $data->time === '11:30:00'
                            && $data->duration === 90
                            && $data->type === AppointmentType::ReAssessment
                            && $data->injuryId === null
                            && $data->notes === 'updated note'
                            && $data->updatePatient === true
                            && $data->patientId === $appt->patient_id
                            && $therapistId === $therapist->user_id;
                    });
            },
        );

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->set('newDate', '2026-07-01')
            ->set('newTimeHour', '11')
            ->set('newTimeMinute', '30')
            ->set('newTimePeriod', 'AM')
            ->set('newDuration', '90')
            ->set('newType', AppointmentType::ReAssessment->value)
            ->set('newNotes', '  updated note  ')
            ->call('saveAppointment')
            ->assertSet('showSlideover', false)
            ->assertSet('isEditing', false)
            ->assertSet('editingApptId', '')
            ->assertNotified();
    });

    it('changes patient_id when saving an edit with another owned patient', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $otherPatient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient);

        actingAs($user);

        $otherName = apptPagePatientDisplayName($otherPatient->user->fresh());

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->set('newDate', '2026-07-15')
            ->set('newTimeHour', '9')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'AM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::FollowUp->value)
            ->set('selectedPatientLabel', $otherName)
            ->set('newPatient', $otherName)
            ->set('selectedPatientId', $otherPatient->id)
            ->call('saveAppointment');

        $fresh = $appt->fresh();
        expect((int) $fresh->patient_id)->toBe((int) $otherPatient->id)
            ->and($fresh->guest_patient_name)->toBeNull();
    });

    it('rejects a foreign patient id when saving an edit', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient);
        $originalPatientId = $appt->patient_id;

        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->set('selectedPatientId', 999_999)
            ->call('saveAppointment')
            ->assertNotified();

        expect((int) $appt->fresh()->patient_id)->toBe((int) $originalPatientId);
    });

    it('reassigns the patient through submitEditAppointmentFromClient', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $otherPatient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-15',
            'time' => '09:00:00',
        ]);

        actingAs($user);

        $otherName = apptPagePatientDisplayName($otherPatient->user->fresh());

        Livewire::test(Appointments::class)
            ->call('submitEditAppointmentFromClient', EncryptedId::encode($appt->id), [
                'newDate' => '2026-07-15',
                'newTimeHour' => '9',
                'newTimeMinute' => '00',
                'newTimePeriod' => 'AM',
                'newDuration' => '45',
                'newType' => AppointmentType::FollowUp->value,
                'newLocationType' => AppointmentLocationType::Clinic->value,
                'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
                'newNotes' => '',
                'newPatient' => $otherName,
                'selectedPatientId' => (int) $otherPatient->id,
                'selectedPatientLabel' => $otherName,
                'injuryId' => 0,
                'originalPatientId' => (int) $patient->id,
            ])
            ->assertSet('isEditing', false);

        expect((int) $appt->fresh()->patient_id)->toBe((int) $otherPatient->id);
    });

    it('surfaces a friendly error when reschedule throws AppointmentNotEditableException', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient);

        actingAs($user);

        $this->mock(
            RescheduleAppointmentAction::class,
            function (MockInterface $mock): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->andThrow(new \App\Domains\Appointments\Exceptions\AppointmentNotEditableException(
                        'raw service message — must be replaced by the friendly one',
                    ));
            },
        );

        Livewire::test(Appointments::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->call('saveAppointment')
            ->assertNotified();
    });

    it('still works in create mode after the page was previously used for an edit', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
        );

        Livewire::test(Appointments::class)
            // The page mounts in create mode — confirm explicitly.
            ->assertSet('isEditing', false)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-08-01')
            ->set('newTimeHour', '10')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'AM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment')
            ->assertNotified();
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Blade rendering — patient field swap on isEditing
// ═════════════════════════════════════════════════════════════════════════════

it('renders the patient picker when editing and still uses the edit labels', function (): void {
    [$user, $therapist] = apptPageMakeTherapist();
    $patient = apptPageMakePatient($therapist);
    $appt = apptPageMakeAppt($therapist, $patient);

    actingAs($user);

    $component = Livewire::test(Appointments::class)
        ->call('openEdit', EncryptedId::encode($appt->id))
        ->assertSee('Edit appointment')
        ->assertSee('Save changes')
        ->assertSeeHtml('id="appt-patient"')
        ->assertSeeHtml('openEditAppointment(detail)')
        ->assertSeeHtml('patientPickerOptionsLocal')
        ->assertDontSee('Patient cannot be changed on an existing appointment.');

    $patientName = apptPagePatientDisplayName($patient->user->fresh());

    expect($patientName)->not->toBeEmpty();
    $component->assertSee($patientName);
});

it('renders the patient dropdown and create label when not editing', function (): void {
    [$user] = apptPageMakeTherapist();
    actingAs($user);

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->assertSet('isEditing', false)
        ->assertSee('New appointment')
        ->assertSee('Save appointment')
        ->assertSeeHtml('id="appt-patient"')
        ->assertDontSee('Patient cannot be changed on an existing appointment.');
});

// ═════════════════════════════════════════════════════════════════════════════
// Status filter — all three calendar views
// ═════════════════════════════════════════════════════════════════════════════

describe('status filter', function () {

    it('day view shows only scheduled when status filter is scheduled', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'scheduled');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('day view shows only completed when status filter is completed', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'completed');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->status)->toBe(AppointmentStatus::Completed);
    });

    it('day view shows only cancelled when status filter is cancelled', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'cancelled');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('day view shows only missed when status filter is missed', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Missed->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'missed');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->status)->toBe(AppointmentStatus::Missed);
    });

    it('day view shows all appointments when status filter is all', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Cancelled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'all');

        expect($component->instance()->getDayAppointments())->toHaveCount(3);
    });

    it('status filter applies to week columns', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'scheduled');

        $may27Appts = apptPageWeekDayAppointments($component->instance(), '2026-05-27');

        expect($may27Appts)->toHaveCount(1);
        expect($may27Appts[0]->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('status filter applies to month grid dot counts', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('statusFilter', 'scheduled');

        $grid = $component->instance()->getMonthGrid();
        $may10 = collect($grid)->firstWhere('date', '2026-05-10');

        expect((int) collect($may10['appointments'])->sum('total'))->toBe(1);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Location filter — mirrors statusFilter Pattern D wiring
// ═════════════════════════════════════════════════════════════════════════════

describe('location filter', function () {

    it('day view shows only clinic when location filter is clinic', function (): void {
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

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('locationFilter', 'clinic');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->location_type)->toBe(AppointmentLocationType::Clinic);
    });

    it('day view shows only private when location filter is private', function (): void {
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

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('locationFilter', 'private');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->location_type)->toBe(AppointmentLocationType::Private);
    });

    it('day view shows both location types when location filter is all', function (): void {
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

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('locationFilter', 'all');

        expect($component->instance()->getDayAppointments())->toHaveCount(2);
    });

    it('location filter combines with status filter (both applied together)', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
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

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('statusFilter', 'scheduled')
            ->set('locationFilter', 'clinic');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->status)->toBe(AppointmentStatus::Scheduled);
        expect($appts[0]->location_type)->toBe(AppointmentLocationType::Clinic);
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

    it('selecting a toolbar patient filters day view to that patient only', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('toolbarSelectedPatientId', $p1->id);

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->patient_id)->toBe($p1->id);
    });

    it('clearing toolbar patient filter shows all patients again', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('toolbarSelectedPatientId', $p1->id);

        expect($component->instance()->getDayAppointments())->toHaveCount(1);

        $component->call('clearToolbarPatient');

        expect($component->instance()->getDayAppointments())->toHaveCount(2);
        expect($component->get('toolbarSelectedPatientId'))->toBe(0);
        expect($component->get('toolbarPatientSearch'))->toBe('');
    });

    it('typing after a selected patient clears selection, refetches calendar, and dispatches appointments-updated', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $p1 = apptPageMakePatient($therapist);
        $p2 = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00']);
        apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->call('selectToolbarPatient', $p1->id, 'Patient One')
            ->assertSet('toolbarSelectedPatientId', $p1->id)
            ->assertDispatched('appointments-updated');

        expect($component->instance()->getDayAppointments())->toHaveCount(1);

        $component
            ->set('toolbarPatientSearch', 'Pa')
            ->assertSet('toolbarSelectedPatientId', 0)
            ->assertDispatched('appointments-updated');

        expect($component->instance()->getDayAppointments())->toHaveCount(2);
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

        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '09:00:00', 'status' => AppointmentStatus::Scheduled->value]);
        apptPageMakeAppt($therapist, $p1, ['date' => '2026-05-27', 'time' => '10:00:00', 'status' => AppointmentStatus::Completed->value]);
        apptPageMakeAppt($therapist, $p2, ['date' => '2026-05-27', 'time' => '11:00:00', 'status' => AppointmentStatus::Scheduled->value]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27)
            ->set('toolbarSelectedPatientId', $p1->id)
            ->set('statusFilter', 'scheduled');

        $appts = $component->instance()->getDayAppointments();
        expect($appts)->toHaveCount(1);
        expect($appts[0]->patient_id)->toBe($p1->id);
        expect($appts[0]->status)->toBe(AppointmentStatus::Scheduled);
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

        $displayName = \App\Domains\Users\Presenters\UserNamePresenter::format($patient->user->fresh());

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
// Week view appointments — Sun–Sat range, query/column key alignment
//
// Regression cover for the "appointment booked on Tuesday shows up in day
// view but is missing from week view" symptom. The week column dates and
// the getForRange() query boundaries MUST agree on calendar boundaries
// (Sunday start) and on the Y-m-d key format used to group results back
// onto the column data structure.
// ═════════════════════════════════════════════════════════════════════════════

describe('week view appointments', function () {

    it('appointment booked on Tuesday appears in week view for that week', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Tuesday May 26, 2026 — inside the Sun May 24 → Sat May 30 week.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-26', 'time' => '10:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $tueAppts = apptPageWeekDayAppointments($component->instance(), '2026-05-26');

        expect($tueAppts)->toHaveCount(1);
        expect((string) $tueAppts[0]->time)->toStartWith('10:');
    });

    it('appointment booked via CreateAppointmentAction appears in week view', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        actingAs($user);

        // Mirror the patient-profile booking path: go through the real
        // CreateAppointmentAction (no mocks) and persist via the service.
        app(CreateAppointmentAction::class)->execute(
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

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $thuAppts = apptPageWeekDayAppointments($component->instance(), '2026-05-28');

        expect($thuAppts)->toHaveCount(1);
    });

    it('getWeekColumnsWithPositions uses Sunday–Saturday boundaries', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Sun May 24 — inclusive start of the target week
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-24', 'time' => '09:00:00']);
        // Sat May 30 — inclusive end of the target week
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-30', 'time' => '09:00:00']);
        // Sat May 23 — previous week, must NOT leak in
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-23', 'time' => '09:00:00']);
        // Sun May 31 — next week, must NOT leak in
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-31', 'time' => '09:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $cols = $component->instance()->getWeekColumnsWithPositions();
        $dates = collect($cols)->pluck('date')->all();

        expect($dates)->toBe([
            '2026-05-24', '2026-05-25', '2026-05-26', '2026-05-27',
            '2026-05-28', '2026-05-29', '2026-05-30',
        ]);

        expect(apptPageWeekDayAppointments($component->instance(), '2026-05-24'))->toHaveCount(1);
        expect(apptPageWeekDayAppointments($component->instance(), '2026-05-30'))->toHaveCount(1);
    });

    it('week column date keys match getForRange query boundaries', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // One appointment on every day of the target week.
        foreach (
            ['2026-05-24', '2026-05-25', '2026-05-26', '2026-05-27',
                '2026-05-28', '2026-05-29', '2026-05-30'] as $date
        ) {
            apptPageMakeAppt($therapist, $patient, ['date' => $date, 'time' => '09:00:00']);
        }

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $cols = $component->instance()->getWeekColumnsWithPositions();

        foreach ($cols as $col) {
            expect(apptPageWeekDayAppointments($component->instance(), $col['date']))
                ->toHaveCount(1, "Column {$col['date']} should have its appointment");
        }
    });

    it('getForRange returns appointments created via CreateAppointmentAction', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        actingAs($user);

        app(CreateAppointmentAction::class)->execute(
            new \App\Domains\Appointments\DTO\CreateAppointmentData(
                therapistId: $therapist->user_id,
                patientId: $patient->id,
                guestPatientName: null,
                date: '2026-05-29', // Friday — inside the target week, not in the past
                time: '10:30:00',
                duration: 60,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
            ),
        );

        $component = Livewire::test(Appointments::class)
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $appts = apptPageWeekDayAppointments($component->instance(), '2026-05-29');

        expect($appts)->toHaveCount(1);
        expect((string) $appts[0]->time)->toStartWith('10:30');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Dynamic time grid — getHourSlots / getGridStartHour / getApptPosition
//
// The grid is no longer hardcoded to 08:00–17:00. It expands around the
// earliest/latest appointment in the active view so an evening session at
// 19:00 or an early-morning session at 06:00 is always visible without
// scrolling past invisible empty hours.
// ═════════════════════════════════════════════════════════════════════════════

describe('dynamic time grid', function () {

    it('returns the default 08:00–17:00 grid when no appointments exist', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        expect($component->instance()->getHourSlots())->toBe([
            '08:00', '09:00', '10:00', '11:00', '12:00',
            '13:00', '14:00', '15:00', '16:00', '17:00',
        ]);
    });

    it('starts 1 hour before the earliest appointment in day view', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '07:00:00']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '14:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $slots = $component->instance()->getHourSlots();

        // earliest 07 → start = 06
        expect($slots[0])->toBe('06:00');
    });

    it('ends 1 hour after the latest appointment end in day view', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // 07:00 is the earliest; the 8-hour minimum cannot push the end past
        // the latest appointment's natural buffer.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '07:00:00']);
        // 18:30 + 45m = 19:15 → ceil(19:15 / 60min) = 20 → end = 21.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '18:30:00', 'duration' => 45]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $slots = $component->instance()->getHourSlots();

        expect($slots)->toContain('19:00');
        expect($slots)->toContain('20:00');
        expect(end($slots))->toBe('21:00');
    });

    it('expands the grid to show the 19:00 slot for an evening 18:30 appointment', function (): void {
        // Regression for the original symptom: the old static 08:00–17:00
        // grid would have rendered the time labels stopping at 17:00 and
        // any 18:30 appointment would have been positioned below the
        // visible grid (or clipped entirely depending on the container).
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '18:30:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $slots = $component->instance()->getHourSlots();

        expect($slots)->toContain('19:00');
    });

    it('enforces a minimum 8-hour span', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // A lone 30-min appointment at noon. Without the floor the grid
        // would be 11:00..13:00 (3 slots) — too narrow to feel like a grid.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '12:00:00', 'duration' => 30]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $slots = $component->instance()->getHourSlots();

        // 8 hours wide → at least 9 inclusive hour labels.
        expect(count($slots))->toBeGreaterThanOrEqual(9);
    });

    it('week view computes the grid range across all 7 days', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Earliest of the week is Monday 06:00.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25', 'time' => '06:00:00']);
        // Latest of the week is Friday 19:00 + 60m = 20:00.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-29', 'time' => '19:00:00', 'duration' => 60]);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'week')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $slots = $component->instance()->getHourSlots();

        // earliest 06 → start = 05; latestEndHour 20 → end = 21.
        expect($slots[0])->toBe('05:00');
        expect(end($slots))->toBe('21:00');
    });

    it('getGridStartHour reflects the dynamic grid start', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '07:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        // earliest 07 → grid starts at 06.
        expect($component->instance()->getGridStartHour())->toBe(6);
    });

    it('getGridStartHour defaults to 8 when no appointments exist', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        expect($component->instance()->getGridStartHour())->toBe(8);
    });

    it('getApptPosition uses the dynamic grid start hour, not a hardcoded 8', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Earliest appt at 07:00 → gridStart = 6.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '07:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        // 07:00 against gridStart=6 is one hour past the top → 1 * 56 = 56px.
        // With the OLD hardcoded base of 8 the offset would have been -112.
        $pos = $component->instance()->getApptPosition('07:00', 45);

        expect($pos['top'])->toBe(56);
        expect($pos['top'])->toBeGreaterThan(0);
    });

    it('appointment at the grid start hour has top = 0', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Earliest 07:00 → gridStart = 6.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '07:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        $pos = $component->instance()->getApptPosition('06:00', 45);

        expect($pos['top'])->toBe(0);
    });

    it('getApptPosition never returns a negative top (clamps to 0)', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Only appt at 12:00 → gridStart = 11.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-27', 'time' => '12:00:00']);

        actingAs($user);

        $component = Livewire::test(Appointments::class)
            ->set('calendarView', 'day')
            ->set('currentYear', 2026)
            ->set('currentMonth', 5)
            ->set('currentDay', 27);

        // Ask for a position before the grid start → safety clamp triggers.
        $pos = $component->instance()->getApptPosition('05:00', 30);

        expect($pos['top'])->toBe(0);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Quick-add slide-over from the month grid
// ═════════════════════════════════════════════════════════════════════════════

describe('openSlideoverForDate', function () {

    it('opens the slide-over with the date pre-filled and form defaults reset', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->set('newPatient', 'stale-text')
            ->set('selectedPatientId', 99)
            ->set('newNotes', 'stale notes')
            ->call('openSlideoverForDate', '2026-05-30')
            ->assertSet('showSlideover', true)
            ->assertSet('newDate', '2026-05-30')
            ->assertSet('newTime', '09:00')
            ->assertSet('newDuration', '45')
            ->assertSet('newType', AppointmentType::FollowUp->value)
            ->assertSet('newPatient', '')
            ->assertSet('selectedPatientId', 0)
            ->assertSet('editingInjuryId', 0)
            ->assertSet('newNotes', '')
            ->assertSet('isEditing', false);
    });

    it('leaves the page in create mode after opening for a date', function (): void {
        // isEditing / editingApptId are #[Locked] — they can never be set
        // by the client, only by `openEdit`. So the contract this test pins
        // is: re-opening the slide-over for a date keeps the create-mode
        // flags pristine even if a previous edit cycle left state in flux.
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideoverForDate', '2026-06-01')
            ->assertSet('isEditing', false)
            ->assertSet('editingApptId', '')
            ->assertSet('newDate', '2026-06-01')
            ->assertSet('showSlideover', true);
    });

    it('silently rejects malformed dates without opening the slide-over', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        Livewire::test(Appointments::class)
            ->call('openSlideoverForDate', 'not-a-date')
            ->assertSet('showSlideover', false);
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
// Clinical context helpers — getVisitNumber / getDayTotalHours / getDetailContext
// These power the day-view visit pulse, the day-header booked-hours badge,
// and the detail modal's "where did we leave off" surface.
// ═════════════════════════════════════════════════════════════════════════════

describe('getVisitNumber', function () {

    it('returns 1 for the only appointment a patient has had', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);
        $appt = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '10:00:00',
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getVisitNumber($appt))->toBe(1);
    });

    it('counts non-cancelled appointments up to and including the given id', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Three real visits — the third one is the row we ask about.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-20']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-22']);
        $third = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25']);

        // A future row exists; it should NOT count for the third visit's ordinal.
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-30']);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getVisitNumber($third))->toBe(3);
    });

    it('excludes cancelled appointments from the count', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-20',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-22']);
        $third = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25']);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        // Two surviving rows ≤ $third->id → ordinal is 2, not 3.
        expect($component->instance()->getVisitNumber($third))->toBe(2);
    });

    it('scopes to the active therapist so cross-therapist history is ignored', function (): void {
        [$user1, $therapist1] = apptPageMakeTherapist();
        [, $therapist2] = apptPageMakeTherapist();

        // Same patient seen by therapist2 first — those rows must NOT bleed
        // into therapist1's "Visit #N" surface for the same patient.
        $patientUser = User::factory()->patient()->create();
        $patientForT1 = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist1->user_id,
        ]);
        $patientForT2 = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist2->user_id,
        ]);

        apptPageMakeAppt($therapist2, $patientForT2, ['date' => '2026-05-10']);
        apptPageMakeAppt($therapist2, $patientForT2, ['date' => '2026-05-15']);

        $firstWithT1 = apptPageMakeAppt($therapist1, $patientForT1, ['date' => '2026-05-25']);

        actingAs($user1);

        $component = Livewire::test(Appointments::class);
        // From therapist1's perspective this is a brand-new patient → ordinal 1.
        expect($component->instance()->getVisitNumber($firstWithT1))->toBe(1);
    });
});

describe('getDayTotalHours', function () {

    it('returns "0m" when no appointments are scheduled for the day', function (): void {
        [$user] = apptPageMakeTherapist();
        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getDayTotalHours())->toBe('0m');
    });

    it('formats minute-only totals when under an hour', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // Frozen day = 2026-05-27. One 45m appointment.
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'duration' => 45,
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getDayTotalHours())->toBe('45m');
    });

    it('returns clean "Xh" when the total lands on a whole hour', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '09:00:00',
            'duration' => 60,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '11:00:00',
            'duration' => 60,
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getDayTotalHours())->toBe('2h');
    });

    it('formats mixed hours and minutes as "Xh Ym"', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        // 60 + 45 + 45 = 150m → "2h 30m"
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27', 'time' => '09:00:00', 'duration' => 60,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27', 'time' => '11:00:00', 'duration' => 45,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27', 'time' => '13:00:00', 'duration' => 45,
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        expect($component->instance()->getDayTotalHours())->toBe('2h 30m');
    });

    it('excludes cancelled appointments from the booked-hours total', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27', 'time' => '09:00:00', 'duration' => 60,
        ]);
        apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'time' => '11:00:00',
            'duration' => 90,
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        actingAs($user);

        $component = Livewire::test(Appointments::class);
        // Cancelled 90m drops out — only the 60m remains.
        expect($component->instance()->getDayTotalHours())->toBe('1h');
    });
});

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

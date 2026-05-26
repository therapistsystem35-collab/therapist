<?php

use App\Filament\Physio\Pages\Appointments;
use App\Domains\Users\Models\User;
use App\Domains\Therapists\Models\TherapistProfile;
use Livewire\Livewire;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Create and authenticate a therapist user.
 * Returns the authenticated User model.
 */
function makeTherapist(): User
{
    $user = User::factory()->create([
        'first_name' => 'Test',
        'last_name'  => 'Therapist',
        'email'      => 'therapist-appt-test-' . uniqid() . '@theralink.test',
        'password'   => bcrypt('password'),
    ]);

    TherapistProfile::factory()->create(['user_id' => $user->id]);

    return $user;
}

// ─────────────────────────────────────────────────────────────────────────────
// Page render
// ─────────────────────────────────────────────────────────────────────────────

it('renders the appointments page for an authenticated therapist', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->assertStatus(200)
        ->assertSee('Appointments');
});

it('shows stat cards on the page', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->assertSee('Sessions this week')
        ->assertSee('Patients this week')
        ->assertSee('Cancelled this week');
});

it('renders in month view by default', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->assertSet('calendarView', 'month');
});

// ─────────────────────────────────────────────────────────────────────────────
// View switching
// ─────────────────────────────────────────────────────────────────────────────

it('switches to week view', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'week')
        ->assertSet('calendarView', 'week');
});

it('switches to day view', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'day')
        ->assertSet('calendarView', 'day');
});

it('switches to day view via switchToDay action', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->call('switchToDay', 2026, 5, 28)
        ->assertSet('calendarView', 'day')
        ->assertSet('currentYear', 2026)
        ->assertSet('currentMonth', 5)
        ->assertSet('currentDay', 28);
});

// ─────────────────────────────────────────────────────────────────────────────
// Navigation
// ─────────────────────────────────────────────────────────────────────────────

it('navigates to the next month', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 5)
        ->set('currentYear', 2026)
        ->call('navigateNext')
        ->assertSet('currentMonth', 6)
        ->assertSet('currentYear', 2026);
});

it('navigates to the previous month', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 5)
        ->set('currentYear', 2026)
        ->call('navigatePrev')
        ->assertSet('currentMonth', 4)
        ->assertSet('currentYear', 2026);
});

it('wraps month forward from December to January', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 12)
        ->set('currentYear', 2026)
        ->call('navigateNext')
        ->assertSet('currentMonth', 1)
        ->assertSet('currentYear', 2027);
});

it('wraps month backward from January to December', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentMonth', 1)
        ->set('currentYear', 2026)
        ->call('navigatePrev')
        ->assertSet('currentMonth', 12)
        ->assertSet('currentYear', 2025);
});

it('navigates to the next week', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'week')
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26)
        ->call('navigateNext')
        ->assertSet('currentDay', 2)   // Jun 2
        ->assertSet('currentMonth', 6);
});

it('navigates to the previous day', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('calendarView', 'day')
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26)
        ->call('navigatePrev')
        ->assertSet('currentDay', 25);
});

it('goes to today', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('currentMonth', 3)
        ->set('currentYear', 2025)
        ->call('goToday')
        ->assertSet('currentYear', 2026)
        ->assertSet('currentMonth', 5)
        ->assertSet('currentDay', 26);
});

// ─────────────────────────────────────────────────────────────────────────────
// Calendar title
// ─────────────────────────────────────────────────────────────────────────────

it('returns correct month title', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('calendarView', 'month')
        ->set('currentYear', 2026)
        ->set('currentMonth', 5);

    expect($component->instance()->getCalendarTitle())->toBe('May 2026');
});

it('returns correct day title', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('calendarView', 'day')
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26);

    expect($component->instance()->getCalendarTitle())->toContain('May 26');
});

// ─────────────────────────────────────────────────────────────────────────────
// Month grid
// ─────────────────────────────────────────────────────────────────────────────

it('returns 42 cells in the month grid', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5);

    $grid = $component->instance()->getMonthGrid();

    expect($grid)->toHaveCount(42);
});

it('marks today correctly in the month grid', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5);

    $grid = $component->instance()->getMonthGrid();

    $todayCell = collect($grid)->firstWhere('date', '2026-05-26');

    expect($todayCell)->not->toBeNull();
    expect($todayCell['isToday'])->toBeTrue();
});

it('marks cells outside current month correctly', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5);

    $grid = $component->instance()->getMonthGrid();

    // First cell is always April 26 (May 2026 starts on Friday)
    $firstCell = $grid[0];

    expect($firstCell['currentMonth'])->toBeFalse();
});

// ─────────────────────────────────────────────────────────────────────────────
// Week columns
// ─────────────────────────────────────────────────────────────────────────────

it('returns 7 columns for the weekly view', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26);

    $cols = $component->instance()->getWeekColumns();

    expect($cols)->toHaveCount(7);
});

it('marks the correct today column in week view', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26);

    $cols = $component->instance()->getWeekColumns();

    $todayCol = collect($cols)->firstWhere('date', '2026-05-26');
    expect($todayCol['isToday'])->toBeTrue();
});

// ─────────────────────────────────────────────────────────────────────────────
// Appointment position calculation
// ─────────────────────────────────────────────────────────────────────────────

it('calculates correct top position for 09:00 appointment', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:00', 45);

    // 09:00 = 1 hour after 08:00 = 56px
    expect($pos['top'])->toBe(56);
});

it('calculates correct top position for 09:30 appointment', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:30', 45);

    // 09:30 = 1.5 hours × 56px = 84px
    expect($pos['top'])->toBe(84);
});

it('calculates correct height for 60 min appointment', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:00', 60);

    // 60 min = 1 hour × 56px = 56px
    expect($pos['height'])->toBe(56);
});

it('enforces minimum height of 36px', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $pos = $component->instance()->getApptPosition('09:00', 15);

    expect($pos['height'])->toBe(36);
});

// ─────────────────────────────────────────────────────────────────────────────
// Search filtering
// ─────────────────────────────────────────────────────────────────────────────

it('filters appointments by patient name search', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('search', 'Sara');

    $appts = $component->instance()->getFilteredAppointments();

    expect(collect($appts)->every(fn($a) =>
        str_contains(strtolower($a['name']), 'sara')
    ))->toBeTrue();
});

it('returns all appointments when search is empty', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('search', '');

    $all  = $component->instance()->getAppointments();
    $filt = $component->instance()->getFilteredAppointments();

    expect(count($filt))->toBe(count($all));
});

it('filters appointments by status', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('statusFilter', 'confirmed');

    $appts = $component->instance()->getFilteredAppointments();

    expect(collect($appts)->every(fn($a) => $a['status'] === 'confirmed'))->toBeTrue();
    expect(count($appts))->toBeGreaterThan(0);
});

it('returns no appointments for non-matching search', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('search', 'zzznomatch999');

    $appts = $component->instance()->getFilteredAppointments();

    expect($appts)->toBeEmpty();
});

// ─────────────────────────────────────────────────────────────────────────────
// Day appointments
// ─────────────────────────────────────────────────────────────────────────────

it('returns appointments for a specific day', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 5)
        ->set('currentDay', 26);

    $appts = $component->instance()->getDayAppointments();

    // May 26 has 3 demo appointments
    expect(count($appts))->toBe(3);
    expect(collect($appts)->every(fn($a) => $a['date'] === '2026-05-26'))->toBeTrue();
});

it('returns empty array for a day with no appointments', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('currentYear', 2026)
        ->set('currentMonth', 6)
        ->set('currentDay', 15);

    $appts = $component->instance()->getDayAppointments();

    expect($appts)->toBeEmpty();
});

// ─────────────────────────────────────────────────────────────────────────────
// Stat card helpers
// ─────────────────────────────────────────────────────────────────────────────

it('returns sessions this week count', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $count = $component->instance()->getWeekSessionsCount();

    expect($count)->toBeInt()->toBeGreaterThanOrEqual(0);
});

it('returns patients this week count', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $count = $component->instance()->getPatientsThisWeekCount();

    expect($count)->toBeInt()->toBeGreaterThanOrEqual(0);
});

it('returns cancelled this week count', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $count = $component->instance()->getCancelledThisWeekCount();

    expect($count)->toBeInt()->toBeGreaterThanOrEqual(0);
});

// ─────────────────────────────────────────────────────────────────────────────
// Slide-over
// ─────────────────────────────────────────────────────────────────────────────

it('opens the slide-over and resets form fields', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('newPatient', 'Old value')
        ->call('openSlideover')
        ->assertSet('showSlideover', true)
        ->assertSet('newPatient', '')
        ->assertSet('showConflictWarn', false);
});

it('closes the slide-over', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->set('showSlideover', true)
        ->call('closeSlideover')
        ->assertSet('showSlideover', false)
        ->assertSet('showConflictWarn', false);
});

it('shows conflict warning on first save attempt', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->assertSet('showConflictWarn', false)
        ->call('saveAppointment')
        ->assertSet('showConflictWarn', true)
        ->assertSet('showSlideover', true);
});

it('closes slide-over on second save attempt after conflict warning', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->call('openSlideover')
        ->call('saveAppointment')   // first — shows warning
        ->call('saveAppointment')   // second — closes
        ->assertSet('showSlideover', false);
});

// ─────────────────────────────────────────────────────────────────────────────
// Detail panel
// ─────────────────────────────────────────────────────────────────────────────

it('opens the detail panel for a valid appointment id', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->call('openDetail', 3)
        ->assertSet('showDetail', true)
        ->assertSet('detailApptId', 3);
});

it('returns the correct appointment from getDetailAppointment', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('detailApptId', 3);

    $detail = $component->instance()->getDetailAppointment();

    expect($detail)->not->toBeNull();
    expect($detail['id'])->toBe(3);
    expect($detail['name'])->toBe('Sara Khalil');
    expect($detail['status'])->toBe('confirmed');
});

it('closes the detail panel', function () {
    actingAs(makeTherapist());

    Livewire::test(Appointments::class)
        ->call('openDetail', 1)
        ->call('closeDetail')
        ->assertSet('showDetail', false)
        ->assertSet('detailApptId', 0);
});

it('returns null from getDetailAppointment when no id is set', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('detailApptId', 0);

    expect($component->instance()->getDetailAppointment())->toBeNull();
});

it('returns null for a non-existent appointment id', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class)
        ->set('detailApptId', 9999);

    expect($component->instance()->getDetailAppointment())->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// Hour slots
// ─────────────────────────────────────────────────────────────────────────────

it('returns 10 hour slots from 08:00 to 17:00', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $slots = $component->instance()->getHourSlots();

    expect($slots)->toHaveCount(10);
    expect($slots[0])->toBe('08:00');
    expect($slots[9])->toBe('17:00');
});

// ─────────────────────────────────────────────────────────────────────────────
// Appointment types & durations
// ─────────────────────────────────────────────────────────────────────────────

it('returns the 4 appointment types from the PRD', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $types = $component->instance()->getAppointmentTypes();

    expect($types)->toBe(['Initial', 'Follow-up', 'Re-assessment', 'Discharge']);
});

it('returns duration options as strings', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $durations = $component->instance()->getDurationOptions();

    expect($durations)->toContain('30');
    expect($durations)->toContain('45');
    expect($durations)->toContain('60');
    expect($durations)->toContain('90');
});

// ─────────────────────────────────────────────────────────────────────────────
// Static data integrity
// ─────────────────────────────────────────────────────────────────────────────

it('all demo appointments have required keys', function () {
    actingAs(makeTherapist());

    $component  = Livewire::test(Appointments::class);
    $required   = ['id','date','time','duration','name','type','status','case'];

    foreach ($component->instance()->getAppointments() as $appt) {
        foreach ($required as $key) {
            expect($appt)->toHaveKey($key);
        }
    }
});

it('all demo appointment statuses are valid', function () {
    actingAs(makeTherapist());

    $valid     = ['scheduled','confirmed','completed','cancelled','noshow'];
    $component = Livewire::test(Appointments::class);

    foreach ($component->instance()->getAppointments() as $appt) {
        expect($appt['status'])->toBeIn($valid);
    }
});

it('all demo appointment types are valid', function () {
    actingAs(makeTherapist());

    $valid     = ['Initial','Follow-up','Re-assessment','Discharge'];
    $component = Livewire::test(Appointments::class);

    foreach ($component->instance()->getAppointments() as $appt) {
        expect($appt['type'])->toBeIn($valid);
    }
});

it('all demo appointment IDs are unique', function () {
    actingAs(makeTherapist());

    $component = Livewire::test(Appointments::class);
    $ids = collect($component->instance()->getAppointments())->pluck('id');

    expect($ids->count())->toBe($ids->unique()->count());
});
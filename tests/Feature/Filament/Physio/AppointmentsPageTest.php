<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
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

/**
 * @return array{0: User, 1: TherapistProfile, 2: Patient}
 */
function apptPageZonedPractice(string $zone): array
{
    [$user, $therapist] = apptPageMakeTherapist();
    $therapist->update(['timezone' => $zone]);

    return [$user, $therapist->fresh(), apptPageMakePatient($therapist)];
}

/**
 * @param  list<array<string, mixed>>  $events
 * @return array<string, mixed>
 */
function apptPageEventFor(array $events, AppointmentSchedule $appointment): array
{
    return collect($events)->firstOrFail(
        fn (array $event): bool => (int) $event['extendedProps']['appointment_id'] === $appointment->id,
    );
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 5, 27, 12, 0, 0));
    cache()->flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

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

});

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

});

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
                date: '2026-05-28',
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

});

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

describe('getDetailContext', function () {

    it('returns the visit number and last session for an open appointment', function (): void {
        [$user, $therapist] = apptPageMakeTherapist();
        $patient = apptPageMakePatient($therapist);

        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-10']);
        apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-17']);
        $current = apptPageMakeAppt($therapist, $patient, ['date' => '2026-05-25']);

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

describe('calendar wall clocks (timezone)', function (): void {
    it('emits offset-less stored wall clocks with the label read from the same instant', function (): void {
        [$user, $therapist, $patient] = apptPageZonedPractice('Africa/Freetown');
        $freetownRow = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05', 'time' => '09:00:00', 'duration' => 45, 'timezone' => 'Africa/Freetown',
        ]);
        $beirutRow = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05', 'time' => '11:00:00', 'duration' => 45, 'timezone' => 'Asia/Beirut',
        ]);

        actingAs($user);
        $events = apptPageCalendarEvents(Livewire::test(Appointments::class)->instance(), '2026-07-05', '2026-07-06');

        $freetown = apptPageEventFor($events, $freetownRow);
        $beirut = apptPageEventFor($events, $beirutRow);

        expect($freetown['start'])->toBe('2026-07-05T09:00:00')
            ->and($freetown['end'])->toBe('2026-07-05T09:45:00')
            ->and($freetown['extendedProps']['detail']['timeLabel'])->toBe('9:00 AM GMT')
            ->and($freetown['extendedProps']['detail']['timezoneAbbreviation'])->toBe('GMT')
            ->and($freetown['extendedProps']['detail']['timezoneMismatchNote'])->toBeNull()
            ->and($beirut['start'])->toBe('2026-07-05T11:00:00')
            ->and($beirut['extendedProps']['detail']['timeLabel'])->toBe('11:00 AM EEST')
            ->and($beirut['extendedProps']['detail']['timezoneAbbreviation'])->toBe('EEST')
            ->and($beirut['extendedProps']['detail']['timezoneMismatchNote'])->toBe('Booked in Beirut Time — your practice is now set to Freetown.');
    });

    it('clips an overnight event at the wall-clock end of its own day', function (): void {
        [$user, $therapist, $patient] = apptPageZonedPractice('America/Toronto');
        $row = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05', 'time' => '23:30:00', 'duration' => 60, 'timezone' => 'America/Toronto',
        ]);

        actingAs($user);
        $event = apptPageEventFor(
            apptPageCalendarEvents(Livewire::test(Appointments::class)->instance(), '2026-07-05', '2026-07-06'),
            $row,
        );

        expect($event['start'])->toBe('2026-07-05T23:30:00')
            ->and($event['end'])->toBe('2026-07-05T23:59:59')
            ->and($event['extendedProps']['continues_next_day'])->toBeTrue();
    });

    it('serves the practice-zone now for the now-indicator', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 22, 30, 0, 'UTC'));
        [$user] = apptPageZonedPractice('America/Toronto');

        actingAs($user);
        $component = Livewire::test(Appointments::class);

        expect($component->instance()->getCalendarNow())->toBe('2026-07-22T18:30:00');
        $component->assertSeeHtml('"now":"2026-07-22T18:30:00"');
    });

    it('persists a drag as the stored wall clock, keeping the label; auto-close follows the practice zone', function (): void {
        Queue::fake();
        [$user, $therapist, $patient] = apptPageZonedPractice('Africa/Freetown');
        $freetownRow = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05', 'time' => '10:00:00', 'duration' => 45, 'timezone' => 'Africa/Freetown',
        ]);
        $beirutRow = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-06', 'time' => '10:00:00', 'duration' => 45, 'timezone' => 'Asia/Beirut',
        ]);

        actingAs($user);
        Livewire::test(Appointments::class)
            ->call('rescheduleFromCalendar', $freetownRow->id, '2026-07-05', '12:00')
            ->assertReturned(true)
            ->call('rescheduleFromCalendar', $beirutRow->id, '2026-07-06', '12:00')
            ->assertReturned(true);

        $freetownFresh = $freetownRow->fresh();
        $beirutFresh = $beirutRow->fresh();

        expect(substr((string) $freetownFresh->time, 0, 5))->toBe('12:00')
            ->and($freetownFresh->timezone)->toBe('Africa/Freetown')
            ->and(substr((string) $beirutFresh->time, 0, 5))->toBe('12:00')
            ->and($beirutFresh->timezone)->toBe('Asia/Beirut');

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, fn ($job): bool => $job->jobId === $freetownFresh->close_job_id
            && Carbon::instance($job->delay)->utc()->toDateTimeString() === '2026-07-05 12:45:00');
        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, fn ($job): bool => $job->jobId === $beirutFresh->close_job_id
            && Carbon::instance($job->delay)->utc()->toDateTimeString() === '2026-07-06 12:45:00');
    });

    it('persists a resize against the practice zone end instant', function (): void {
        Queue::fake();
        [$user, $therapist, $patient] = apptPageZonedPractice('Africa/Freetown');
        $row = apptPageMakeAppt($therapist, $patient, [
            'date' => '2026-07-05', 'time' => '10:00:00', 'duration' => 45, 'timezone' => 'Africa/Freetown',
        ]);

        actingAs($user);
        Livewire::test(Appointments::class)
            ->call('resizeFromCalendar', $row->id, '2026-07-05', '10:00', 60)
            ->assertReturned(true);

        $fresh = $row->fresh();
        expect($fresh->duration)->toBe(60)
            ->and(substr((string) $fresh->time, 0, 5))->toBe('10:00')
            ->and($fresh->timezone)->toBe('Africa/Freetown');

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, fn ($job): bool => $job->jobId === $fresh->close_job_id
            && Carbon::instance($job->delay)->utc()->toDateTimeString() === '2026-07-05 11:00:00');
    });
});

<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Listeners\SyncBookingStrikeListener;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * Review pass, part 2: proof that the shared code the booking feature touched behaves as before.
 * See docs/najdi/audits/online-booking-shared-changes-review.md.
 */

// ─── 2. The lock ────────────────────────────────────────────────────────────

it('still takes the lock with pg_advisory_xact_lock and the key derived in SQL', function (): void {
    $source = (string) file_get_contents(base_path('app/Domains/Booking/Services/BookingLockService.php'));

    expect($source)->toContain('SELECT pg_advisory_xact_lock(hashtext(\'booking_therapist:\' || ?::text))');
});

// ─── 4. updateStatus event ──────────────────────────────────────────────────

/**
 * @return list<string> the SQL of every statement run by $work that touches a booking table
 */
function bookingQueriesDuring(Closure $work): array
{
    $seen = [];
    DB::listen(function ($query) use (&$seen): void {
        if (str_contains($query->sql, 'booking_')) {
            $seen[] = $query->sql;
        }
    });
    $work();

    return $seen;
}

function reviewAppointment(User $therapist, ?App\Domains\Therapists\Models\TherapistLocation $location, array $overrides = []): AppointmentSchedule
{
    return availabilityAppointment($therapist, $location, '2026-10-30', '10:00', 45, $overrides);
}

it('dispatches the status event only after the outermost transaction commits, and its listener is synchronous', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $appointment = reviewAppointment($therapist, $location);
    $heard = [];
    Event::listen(AppointmentStatusChanged::class, function (AppointmentStatusChanged $event) use (&$heard): void {
        $heard[] = $event->to;
    });

    DB::transaction(function () use ($appointment, &$heard): void {
        app(AppointmentRepository::class)->updateStatus($appointment->id, AppointmentStatus::Completed, AppointmentStatusSource::System);

        expect($heard)->toBe([]);
    });

    expect($heard)->toBe([AppointmentStatus::Completed])
        ->and(is_subclass_of(SyncBookingStrikeListener::class, ShouldQueue::class))->toBeFalse();
});

it('completes the appointment through the auto close job path with the flag off and runs no booking query', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.enabled', false);
    $appointment = reviewAppointment($therapist, $location, ['close_job_id' => 'job-1']);

    $queries = bookingQueriesDuring(fn () => app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'job-1'));

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($queries)->toBe([])
        ->and(AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->latest('id')->first()->source)->toBe(AppointmentStatusSource::System);
});

it('completes the appointment through the auto close job path with the flag on and still runs no booking query for a manual appointment', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $appointment = reviewAppointment($therapist, $location, ['close_job_id' => 'job-1']);

    $queries = bookingQueriesDuring(fn () => app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'job-1'));

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)->and($queries)->toBe([]);
});

/**
 * An online booked appointment with its accepted request, so the strike sync really runs for it.
 */
function reviewOnlineAppointment(User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, array $overrides = []): AppointmentSchedule
{
    $appointment = reviewAppointment($therapist, $location, array_merge(['source' => App\Domains\Appointments\Enums\AppointmentSource::OnlineBooking->value], $overrides));
    App\Domains\Booking\Models\BookingRequest::factory()->accepted($appointment->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
    ]);

    return $appointment;
}

it('never fails or undoes a status change when the strike sync throws (auto close, cancel, mark no show, revert)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $strikes = Mockery::mock(App\Domains\Booking\Interface\IStrikeRepository::class);
    $strikes->shouldReceive('findForAppointment')->andThrow(new RuntimeException('boom'));
    app()->instance(App\Domains\Booking\Interface\IStrikeRepository::class, $strikes);
    $service = app(AppointmentService::class);

    $auto = reviewOnlineAppointment($therapist, $location, ['close_job_id' => 'job-1']);
    app(CloseAppointmentAtEndTimeAction::class)->execute($auto->id, 'job-1');
    expect($auto->refresh()->status)->toBe(AppointmentStatus::Completed);

    $cancel = reviewOnlineAppointment($therapist, $location);
    $service->cancel($cancel->id, $therapist->id);
    expect($cancel->refresh()->status)->toBe(AppointmentStatus::Cancelled);

    $missed = reviewOnlineAppointment($therapist, $location, ['date' => '2026-11-20']);
    $service->markNoShow($missed->id, $therapist->id);
    expect($missed->refresh()->status)->toBe(AppointmentStatus::Missed);

    $service->revertToScheduled($missed->id, $therapist->id);
    expect($missed->refresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('never fails a status change even when the strike listener itself cannot be built', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $armed = false;
    $attempts = 0;
    app()->bind(App\Domains\Booking\Interface\IStrikeRepository::class, function () use (&$armed, &$attempts) {
        if ($armed) {
            $attempts++;

            throw new RuntimeException('cannot resolve');
        }

        return new App\Domains\Booking\Repositories\StrikeRepository;
    });
    $armed = true;

    $appointment = reviewAppointment($therapist, $location, ['close_job_id' => 'job-1']);
    app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'job-1');

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)->and($attempts)->toBeGreaterThan(0);
});

// ─── 5. create() and log() optional parameters ──────────────────────────────

function reviewCreateData(User $therapist, int $locationId): CreateAppointmentData
{
    return new CreateAppointmentData(
        therapistId: $therapist->id, patientId: null, guestPatientName: 'Walk In', date: '2026-11-20', time: '10:00', duration: 45,
        type: AppointmentType::FollowUp, injuryId: null, notes: null, locationType: AppointmentLocationType::Clinic, therapistLocationId: $locationId,
    );
}

it('creates an appointment exactly as before when the caller passes no second argument', function (): void {
    [$therapist, [$location]] = acceptSetUp();

    $appointment = app(AppointmentService::class)->create(reviewCreateData($therapist, $location->id));

    $event = AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->sole();
    $audit = AuditLog::query()->where('action', 'appointment.location_type.set')->sole();

    expect($event->source)->toBe(AppointmentStatusSource::Therapist)
        ->and((int) $event->actor_id)->toBe($therapist->id)
        ->and($audit->user_id)->toBe($therapist->id)
        ->and($audit->actor_type)->toBeNull();
});

it('records the system as the actor only when bySystem is passed', function (): void {
    [$therapist, [$location]] = acceptSetUp();

    $appointment = app(AppointmentService::class)->create(reviewCreateData($therapist, $location->id), true);

    $event = AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->sole();
    $audit = AuditLog::query()->where('action', 'appointment.location_type.set')->sole();

    expect($event->source)->toBe(AppointmentStatusSource::System)->and($event->actor_id)->toBeNull()
        ->and($audit->user_id)->toBeNull()->and($audit->actor_type)->toBe(AuditActorType::System);
});

it('keeps the audit log signature for old callers: the new parameter is last, defaulted, and resolves the signed in actor', function (): void {
    [$therapist] = acceptSetUp();
    $service = app(AuditLogService::class);
    $parameters = (new ReflectionMethod(AuditLogService::class, 'log'))->getParameters();

    // hashClientIp (Part C, PB2) is appended last and defaults to null, so positional callers are unchanged.
    expect(array_map(fn ($p) => $p->getName(), $parameters))->toBe(['action', 'target', 'actorId', 'oldValues', 'newValues', 'entityType', 'entityId', 'actorType', 'withoutActor', 'hashClientIp'])
        ->and($parameters[8]->isDefaultValueAvailable() && $parameters[8]->getDefaultValue() === false)->toBeTrue()
        ->and($parameters[9]->isDefaultValueAvailable() && $parameters[9]->getDefaultValue() === null)->toBeTrue();

    $row = $service->log('review.old_caller', null, null, [], ['a' => 1], 'thing', 7);
    $explicit = $service->log('review.old_caller', null, $therapist->id, [], [], 'thing', 7);
    $suppressed = $service->log('review.new_caller', null, null, [], [], 'thing', 7, AuditActorType::System, true);

    expect($row->user_id)->toBe($therapist->id)->and($row->actor_type)->toBeNull()
        ->and($explicit->user_id)->toBe($therapist->id)
        ->and($suppressed->user_id)->toBeNull();
});

it('uses the new optional parameters only from the booking code and the one service method that defines them', function (): void {
    $users = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match('/withoutActor\s*:\s*|->create\([^;]*,\s*bySystem\s*:|->create\([^;]*,\s*true\)/s', $source) === 1) {
            $users[] = str_replace(base_path().'/', '', $file->getPathname());
        }
    }

    foreach ($users as $path) {
        expect(str_starts_with($path, 'app/Domains/Booking/') || $path === 'app/Domains/Appointments/Services/AppointmentService.php')->toBeTrue("unexpected use in {$path}");
    }
});

// ─── 6. Manual booking modal ────────────────────────────────────────────────

function reviewManualDraft(int $locationId): array
{
    return [
        'newDate' => '2026-11-04', 'newTimeHour' => '10', 'newTimeMinute' => '00', 'newTimePeriod' => 'AM',
        'newDuration' => '45', 'newType' => 'followup', 'newLocationType' => 'clinic',
        'newTherapistLocationId' => (string) $locationId, 'newNotes' => '',
        'newPatient' => 'Walk In Person', 'selectedPatientId' => 0, 'selectedPatientLabel' => '',
    ];
}

it('shows nothing and saves at once for a therapist with online booking off, flag on or off', function (): void {
    foreach ([true, false] as $flag) {
        [$therapist, [$location]] = acceptSetUp();
        config()->set('booking.enabled', $flag);
        App\Domains\Booking\Models\BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
        availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);
        $before = AppointmentSchedule::query()->count();

        $modal = Livewire\Livewire::test(AppointmentBookingModal::class)
            ->call('saveAppointmentFromClient', reviewManualDraft($location->id))
            ->assertSet('capacityWarning', null)
            ->assertDontSeeHtml('data-capacity-warning');

        expect(AppointmentSchedule::query()->count())->toBe($before + 1);
    }
});

it('runs no booking query at all in the manual modal while the flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.enabled', false);

    $queries = bookingQueriesDuring(fn () => Livewire\Livewire::test(AppointmentBookingModal::class)->call('saveAppointmentFromClient', reviewManualDraft($location->id)));

    expect($queries)->toBe([]);
});

// ─── 8. Notification type enum ──────────────────────────────────────────────

it('only appended the booking notification types, no existing value renamed or reordered', function (): void {
    $values = array_map(fn (SystemNotificationType $case) => $case->value, SystemNotificationType::cases());
    $original = $values;
    // booking_message_failed went with the patient messages in T15. Part C appended the booking_confirmed
    // delivery failure and the two pending request nudges after them.
    $newCases = [
        'booking_request', 'booking_confirmed', 'booking_cancelled', 'booking_link_paused',
        'booking_confirmation_failed', 'booking_request_expiring', 'booking_request_expired',
    ];
    $count = count($newCases);

    expect(array_slice($values, -$count))->toBe($newCases)
        ->and(array_slice($original, -$count - 1, 1))->toBe(['admin_broadcast'])
        ->and(count($values))->toBe(count(array_unique($values)));

    // The cases that existed before booking, in their original order (git show eb17f5ae:...SystemNotificationType.php).
    $before = (string) file_get_contents(__DIR__.'/Support/system-notification-types-before-booking.txt');
    expect(array_slice($values, 0, count($values) - $count))->toBe(array_values(array_filter(explode("\n", $before))));
});

// ─── 10. Calendar JS ────────────────────────────────────────────────────────

it('keeps the two calendar script edits wired to names the PHP side really uses', function (): void {
    $js = (string) file_get_contents(base_path('resources/js/filament/appointments-calendar.js'));
    $sheet = (string) file_get_contents(base_path('app/Filament/Physio/Livewire/BookingRequestsSheet.php'));
    $page = (string) file_get_contents(base_path('app/Filament/Physio/Pages/Appointments.php'));

    expect($js)->toContain("dispatch('open-booking-requests')")->and($sheet)->toContain("#[On('open-booking-requests')]")
        ->and($js)->toContain('extendedProps.pending_request')->and($page)->toContain("'pending_request' => true")
        ->and($js)->toContain('detail?.isOnlineBooked')->and(file_get_contents(base_path('app/Filament/Physio/Support/AppointmentDetailPayload.php')))->toContain("'isOnlineBooked'");
});

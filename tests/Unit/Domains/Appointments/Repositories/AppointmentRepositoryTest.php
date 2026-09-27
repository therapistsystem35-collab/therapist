<?php

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;

// ─────────────────────────────────────────────────────────────────────────────
// Local test setup helpers — no global state
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @return array{TherapistProfile, User}
 */
function repoMakeTherapist(): array
{
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    return [$therapist, $user];
}

function repoMakePatient(TherapistProfile $therapist): Patient
{
    $patientUser = User::factory()->create();

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function repoMakeAppt(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-06-01',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => 'scheduled',
    ], $overrides));
}

beforeEach(function () {
    $this->repo = new AppointmentRepository;
});

// ═════════════════════════════════════════════════════════════════════════════
// getForMonth
// ═════════════════════════════════════════════════════════════════════════════

describe('getForMonth', function () {

    it('returns only this therapist appointments', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p1 = repoMakePatient($t1);
        $p2 = repoMakePatient($t2);

        repoMakeAppt($t1, $p1, ['date' => '2026-06-05']);
        repoMakeAppt($t1, $p1, ['date' => '2026-06-10', 'time' => '11:00:00']);
        repoMakeAppt($t2, $p2, ['date' => '2026-06-05']);

        $result = $this->repo->getForMonth($t1->user_id, 2026, 6);

        expect($result)->toBeInstanceOf(Collection::class);
        // Two distinct (date, status) groups for therapist 1
        expect($result)->toHaveCount(2);
    });

    it('groups correctly by date and status', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-05', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-05', 'time' => '10:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-05', 'time' => '11:00:00', 'status' => 'cancelled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-06', 'time' => '09:00:00', 'status' => 'scheduled']);

        $result = $this->repo->getForMonth($t->user_id, 2026, 6);

        // (2026-06-05, scheduled), (2026-06-05, cancelled), (2026-06-06, scheduled) → 3 groups
        expect($result)->toHaveCount(3);

        $scheduledJune5 = $result->first(fn ($r) => $r->date->format('Y-m-d') === '2026-06-05' && $r->status === AppointmentStatus::Scheduled);
        expect((int) $scheduledJune5->total)->toBe(2);

        $cancelledJune5 = $result->first(fn ($r) => $r->date->format('Y-m-d') === '2026-06-05' && $r->status === AppointmentStatus::Cancelled);
        expect((int) $cancelledJune5->total)->toBe(1);
    });

    it('does not include other months', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-30']);
        repoMakeAppt($t, $p, ['date' => '2026-07-01', 'time' => '11:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-05-31', 'time' => '12:00:00']);

        $result = $this->repo->getForMonth($t->user_id, 2026, 6);

        expect($result)->toHaveCount(1);
        expect($result->first()->date->format('Y-m-d'))->toBe('2026-06-30');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// getForRange
// ═════════════════════════════════════════════════════════════════════════════

describe('getForRange', function () {

    it('returns only this therapist appointments', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p1 = repoMakePatient($t1);
        $p2 = repoMakePatient($t2);

        repoMakeAppt($t1, $p1, ['date' => '2026-06-01']);
        repoMakeAppt($t2, $p2, ['date' => '2026-06-01']);

        $result = $this->repo->getForRange($t1->user_id, '2026-06-01', '2026-06-07');

        expect($result)->toHaveCount(1);
        expect($result->first()->therapist_id)->toBe($t1->user_id);
    });

    it('rejects ranges longer than MAX_RANGE_DAYS', function () {
        [$t] = repoMakeTherapist();

        expect(fn () => $this->repo->getForRange(
            $t->user_id,
            '2026-01-01',
            '2026-03-15',
        ))->toThrow(InvalidArgumentException::class);
    });

    it('allows a full calendar month within MAX_RANGE_DAYS', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        repoMakeAppt($t, $p, ['date' => '2026-01-15']);

        $result = $this->repo->getForRange($t->user_id, '2026-01-01', '2026-01-31');

        expect($result)->toHaveCount(1);
    });

    it('eager loads patient user name and injury title', function () {
        [$t, $therapistUser] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $injury = Injury::factory()->create([
            'user_id' => $p->user_id,
            'therapist_id' => $therapistUser->id,
            'title' => 'Right knee ACL',
        ]);

        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'injury_id' => $injury->id]);

        $result = $this->repo->getForRange($t->user_id, '2026-06-01', '2026-06-07');

        $appt = $result->first();
        expect($appt->relationLoaded('patient'))->toBeTrue();
        expect($appt->relationLoaded('injury'))->toBeTrue();
        expect($appt->patient->relationLoaded('user'))->toBeTrue();
        expect($appt->injury->title)->toBe('Right knee ACL');
        expect($appt->patient->user->first_name)->not->toBeNull();
        expect($appt->patient->user->last_name)->not->toBeNull();
    });

    it('orders by date then time ascending', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-03', 'time' => '11:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '15:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '08:00:00']);

        $result = $this->repo->getForRange($t->user_id, '2026-06-01', '2026-06-07');

        expect($result->pluck('date')->map(fn ($d) => $d->format('Y-m-d'))->toArray())
            ->toBe(['2026-06-01', '2026-06-01', '2026-06-03']);

        // First two are same date — verify time ordering on those
        expect((string) $result[0]->time)->toStartWith('08');
        expect((string) $result[1]->time)->toStartWith('15');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// getForDate
// ═════════════════════════════════════════════════════════════════════════════

describe('getForDate', function () {

    it('returns only appointments on that specific date', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'time' => '09:00:00']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01');

        expect($result)->toHaveCount(1);
        expect($result->first()->date->format('Y-m-d'))->toBe('2026-06-01');
    });

    it('orders by time ascending', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '15:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '08:00:00']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '12:00:00']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01');

        expect((string) $result[0]->time)->toStartWith('08');
        expect((string) $result[1]->time)->toStartWith('12');
        expect((string) $result[2]->time)->toStartWith('15');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// findForTherapist
// ═════════════════════════════════════════════════════════════════════════════

describe('findForTherapist', function () {

    it('returns null for wrong therapist', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p = repoMakePatient($t1);

        $appt = repoMakeAppt($t1, $p);

        expect($this->repo->findForTherapist($appt->id, $t2->user_id))->toBeNull();
    });

    it('returns null for non-existent id', function () {
        [$t] = repoMakeTherapist();

        expect($this->repo->findForTherapist(999999, $t->user_id))->toBeNull();
    });

    it('returns the model for correct therapist', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p);

        $found = $this->repo->findForTherapist($appt->id, $t->user_id);

        expect($found)->toBeInstanceOf(AppointmentSchedule::class);
        expect($found->id)->toBe($appt->id);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// create
// ═════════════════════════════════════════════════════════════════════════════

describe('create', function () {

    it('always sets status to scheduled regardless of input', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $appt = $this->repo->create([
            'therapist_id' => $t->user_id,
            'patient_id' => $p->id,
            'date' => '2026-06-01',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => 'cancelled', // intentionally dirty
        ]);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('always sets workout_session_id to null regardless of input', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $appt = $this->repo->create([
            'therapist_id' => $t->user_id,
            'patient_id' => $p->id,
            'date' => '2026-06-01',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'workout_session_id' => 9999, // intentionally dirty
        ]);

        expect($appt->fresh()->workout_session_id)->toBeNull();
    });

    it('persists every supplied non-protected field', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $appt = $this->repo->create([
            'therapist_id' => $t->user_id,
            'patient_id' => $p->id,
            'date' => '2026-06-15',
            'time' => '14:30:00',
            'duration' => 60,
            'type' => 'initial',
            'notes' => 'Bring x-ray',
        ]);

        $fresh = $appt->fresh();
        expect($fresh->date->format('Y-m-d'))->toBe('2026-06-15');
        expect((string) $fresh->time)->toStartWith('14:30');
        expect($fresh->duration)->toBe(60);
        expect($fresh->notes)->toBe('Bring x-ray');
    });

    it('defaults location_type to clinic when omitted', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $appt = $this->repo->create([
            'therapist_id' => $t->user_id,
            'patient_id' => $p->id,
            'date' => '2026-06-15',
            'time' => '14:30:00',
            'duration' => 60,
            'type' => 'initial',
        ]);

        expect($appt->fresh()->location_type)->toBe(\App\Domains\Appointments\Enums\AppointmentLocationType::Clinic);
    });

    it('persists an explicitly supplied location_type', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $appt = $this->repo->create([
            'therapist_id' => $t->user_id,
            'patient_id' => $p->id,
            'date' => '2026-06-15',
            'time' => '14:30:00',
            'duration' => 60,
            'type' => 'initial',
            'location_type' => 'private',
        ]);

        expect($appt->fresh()->location_type)->toBe(\App\Domains\Appointments\Enums\AppointmentLocationType::Private);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// update
// ═════════════════════════════════════════════════════════════════════════════

describe('update', function () {

    it('does not change status', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['status' => 'scheduled']);

        $this->repo->update($appt->id, [
            'date' => '2026-07-01',
            'status' => 'cancelled', // must be ignored
        ]);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('does not change timezone even when the payload includes it', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['timezone' => 'America/Toronto']);

        $this->repo->update($appt->id, [
            'date' => '2026-07-01',
            'timezone' => 'Europe/London',
        ]);

        expect($appt->fresh()->timezone)->toBe('America/Toronto');
    });

    it('persists patient_id when provided', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p1);

        $this->repo->update($appt->id, [
            'patient_id' => $p2->id,
            'guest_patient_name' => null,
            'duration' => 60,
        ]);

        $fresh = $appt->fresh();
        expect($fresh->patient_id)->toBe($p2->id);
        expect($fresh->duration)->toBe(60);
    });

    it('does not change therapist_id', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p = repoMakePatient($t1);
        $appt = repoMakeAppt($t1, $p);

        $this->repo->update($appt->id, [
            'therapist_id' => $t2->user_id, // must be ignored
            'duration' => 90,
        ]);

        $fresh = $appt->fresh();
        expect($fresh->therapist_id)->toBe($t1->user_id);
        expect($fresh->duration)->toBe(90);
    });

    it('does not change workout_session_id', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p);

        $this->repo->update($appt->id, [
            'workout_session_id' => 999, // must be ignored
            'notes' => 'Updated',
        ]);

        $fresh = $appt->fresh();
        expect($fresh->workout_session_id)->toBeNull();
        expect($fresh->notes)->toBe('Updated');
    });

    it('returns the fresh updated model', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['duration' => 45]);

        $returned = $this->repo->update($appt->id, ['duration' => 90]);

        expect($returned)->toBeInstanceOf(AppointmentSchedule::class);
        expect($returned->duration)->toBe(90);
    });

    it('persists a changed location_type', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['location_type' => 'clinic']);

        $this->repo->update($appt->id, ['location_type' => 'private']);

        expect($appt->fresh()->location_type)->toBe(\App\Domains\Appointments\Enums\AppointmentLocationType::Private);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// updateStatus
// ═════════════════════════════════════════════════════════════════════════════

describe('updateStatus', function () {

    it('only changes the status column', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, [
            'date' => '2026-06-01',
            'time' => '10:00:00',
            'duration' => 45,
            'notes' => 'Original notes',
        ]);

        $this->repo->updateStatus($appt->id, AppointmentStatus::Completed, AppointmentStatusSource::Therapist, (int) $t->user_id);

        $fresh = $appt->fresh();
        expect($fresh->status)->toBe(AppointmentStatus::Completed);
        expect($fresh->date->format('Y-m-d'))->toBe('2026-06-01');
        expect((string) $fresh->time)->toStartWith('10:00');
        expect($fresh->duration)->toBe(45);
        expect($fresh->notes)->toBe('Original notes');
    });

    it('stores the enum backed value as string', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p);

        $this->repo->updateStatus($appt->id, AppointmentStatus::Missed, AppointmentStatusSource::Therapist);

        $raw = \Illuminate\Support\Facades\DB::table('appointment_schedules')
            ->where('id', $appt->id)
            ->value('status');

        expect($raw)->toBe('missed');
    });

    it('returns void', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p);

        $result = $this->repo->updateStatus($appt->id, AppointmentStatus::Cancelled, AppointmentStatusSource::Therapist);

        expect($result)->toBeNull();
    });

    it('records the status source and appends a status event', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['status' => AppointmentStatus::Scheduled->value]);

        $this->repo->updateStatus($appt->id, AppointmentStatus::Completed, AppointmentStatusSource::System);

        expect($appt->fresh()->status_source)->toBe(AppointmentStatusSource::System);

        $event = AppointmentStatusEvent::query()->where('appointment_schedule_id', $appt->id)->sole();

        expect($event->from_status)->toBe('scheduled')
            ->and($event->to_status)->toBe('completed')
            ->and($event->source)->toBe(AppointmentStatusSource::System)
            ->and($event->actor_id)->toBeNull()
            ->and($event->therapist_id)->toBe((int) $t->user_id);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// delete
// ═════════════════════════════════════════════════════════════════════════════

describe('delete', function () {

    it('removes the row', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p);

        $this->repo->delete($appt->id, AppointmentStatusSource::Therapist, (int) $t->user_id);

        expect(AppointmentSchedule::query()->find($appt->id))->toBeNull();
    });

    it('keeps a deleted event after the row is gone', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);
        $appt = repoMakeAppt($t, $p, ['status' => AppointmentStatus::Missed->value]);

        $this->repo->delete($appt->id, AppointmentStatusSource::Therapist, (int) $t->user_id);

        $event = AppointmentStatusEvent::query()->where('appointment_schedule_id', $appt->id)->sole();

        expect($event->from_status)->toBe('missed')
            ->and($event->to_status)->toBe(AppointmentStatusEvent::DELETED)
            ->and($event->actor_id)->toBe((int) $t->user_id)
            ->and($event->therapist_id)->toBe((int) $t->user_id);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Counts
// ═════════════════════════════════════════════════════════════════════════════

describe('countForWeek', function () {

    it('excludes cancelled and missed', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        foreach (['scheduled', 'completed', 'cancelled', 'missed'] as $i => $status) {
            repoMakeAppt($t, $p, [
                'date' => '2026-06-01',
                'time' => sprintf('%02d:00:00', 9 + $i),
                'status' => $status,
            ]);
        }

        $count = $this->repo->countForWeek($t->user_id, '2026-06-01', '2026-06-07');

        expect($count)->toBe(2);
    });

    it('scopes to the therapist and range', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p1 = repoMakePatient($t1);
        $p2 = repoMakePatient($t2);

        repoMakeAppt($t1, $p1, ['date' => '2026-06-01']);
        repoMakeAppt($t1, $p1, ['date' => '2026-06-08', 'time' => '09:00:00']); // outside window
        repoMakeAppt($t2, $p2, ['date' => '2026-06-01', 'time' => '11:00:00']); // other therapist

        $count = $this->repo->countForWeek($t1->user_id, '2026-06-01', '2026-06-07');

        expect($count)->toBe(1);
    });
});

describe('countByStatusForWeek', function () {

    it('counts only the matching status in the window', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-03', 'time' => '11:00:00', 'status' => 'cancelled']);

        expect($this->repo->countByStatusForWeek(
            $t->user_id,
            AppointmentStatus::Completed,
            '2026-06-01',
            '2026-06-07'
        ))->toBe(2);

        expect($this->repo->countByStatusForWeek(
            $t->user_id,
            AppointmentStatus::Cancelled,
            '2026-06-01',
            '2026-06-07'
        ))->toBe(1);
    });
});

describe('countUniquePatientsForWeek', function () {

    it('counts distinct patients not appointments', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        // p1 has 3 appointments in the window
        repoMakeAppt($t, $p1, ['date' => '2026-06-01', 'time' => '09:00:00']);
        repoMakeAppt($t, $p1, ['date' => '2026-06-02', 'time' => '09:00:00']);
        repoMakeAppt($t, $p1, ['date' => '2026-06-03', 'time' => '09:00:00']);
        // p2 has 1 appointment in the window
        repoMakeAppt($t, $p2, ['date' => '2026-06-04', 'time' => '09:00:00']);

        $count = $this->repo->countUniquePatientsForWeek($t->user_id, '2026-06-01', '2026-06-07');

        expect($count)->toBe(2);
    });

    it('excludes cancelled and missed when counting distinct patients', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        repoMakeAppt($t, $p1, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-02', 'time' => '09:00:00', 'status' => 'cancelled']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-03', 'time' => '09:00:00', 'status' => 'missed']);

        // p2's only appointments are cancelled/missed, so only p1 counts
        $count = $this->repo->countUniquePatientsForWeek($t->user_id, '2026-06-01', '2026-06-07');

        expect($count)->toBe(1);
    });
});

describe('countForDate', function () {

    it('counts every appointment on today regardless of status', function (): void {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '11:00:00', 'status' => 'missed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '12:00:00', 'status' => 'cancelled']);

        expect($this->repo->countForDate($t->user_id, '2026-06-01'))->toBe(4);
    });

    it('ignores other dates and other therapists', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p1 = repoMakePatient($t1);
        $p2 = repoMakePatient($t2);

        repoMakeAppt($t1, $p1, ['date' => '2026-06-01', 'time' => '09:00:00']);
        // Wrong date.
        repoMakeAppt($t1, $p1, ['date' => '2026-06-02', 'time' => '09:00:00']);
        // Same date but a different therapist.
        repoMakeAppt($t2, $p2, ['date' => '2026-06-01', 'time' => '10:00:00']);

        expect($this->repo->countForDate($t1->user_id, '2026-06-01'))->toBe(1);
    });
});

describe('countForRange', function () {

    it('counts every row in the inclusive range when status is null', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        // Inside the range — every status counted.
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-04', 'time' => '09:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-07', 'time' => '09:00:00', 'status' => 'cancelled']);
        // Outside the range — excluded.
        repoMakeAppt($t, $p, ['date' => '2026-06-08', 'time' => '09:00:00', 'status' => 'scheduled']);

        expect($this->repo->countForRange($t->user_id, '2026-06-01', '2026-06-07'))->toBe(3);
    });

    it('narrows by status when one is supplied', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-03', 'time' => '09:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-04', 'time' => '09:00:00', 'status' => 'cancelled']);

        expect($this->repo->countForRange(
            therapistId: $t->user_id,
            start: '2026-06-01',
            end: '2026-06-07',
            status: 'scheduled',
        ))->toBe(2);
    });

    it('scopes to the therapist', function () {
        [$t1] = repoMakeTherapist();
        [$t2] = repoMakeTherapist();
        $p1 = repoMakePatient($t1);
        $p2 = repoMakePatient($t2);

        repoMakeAppt($t1, $p1, ['date' => '2026-06-01', 'time' => '09:00:00']);
        repoMakeAppt($t2, $p2, ['date' => '2026-06-02', 'time' => '09:00:00']);

        expect($this->repo->countForRange($t1->user_id, '2026-06-01', '2026-06-07'))->toBe(1);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Status + patient filter on getForDate
// ═════════════════════════════════════════════════════════════════════════════

describe('getForDate with filters', function () {

    it('returns only the matching status when status filter is set', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '11:00:00', 'status' => 'cancelled']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01', status: 'scheduled');

        expect($result)->toHaveCount(1);
        expect($result->first()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('returns only the matching patient when patientId filter is set', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        repoMakeAppt($t, $p1, ['date' => '2026-06-01', 'time' => '09:00:00']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-01', 'time' => '10:00:00']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01', patientId: $p1->id);

        expect($result)->toHaveCount(1);
        expect($result->first()->patient_id)->toBe($p1->id);
    });

    it('applies both status and patient filters simultaneously', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        repoMakeAppt($t, $p1, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p1, ['date' => '2026-06-01', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-01', 'time' => '11:00:00', 'status' => 'scheduled']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01', status: 'scheduled', patientId: $p1->id);

        expect($result)->toHaveCount(1);
        expect($result->first()->patient_id)->toBe($p1->id);
        expect($result->first()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('returns all appointments when no filters are passed', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '11:00:00', 'status' => 'cancelled']);

        $result = $this->repo->getForDate($t->user_id, '2026-06-01');

        expect($result)->toHaveCount(3);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Status + patient filter on getForRange
// ═════════════════════════════════════════════════════════════════════════════

describe('getForRange with filters', function () {

    it('returns only the matching status when status filter is set', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'time' => '09:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-03', 'time' => '09:00:00', 'status' => 'cancelled']);

        $result = $this->repo->getForRange($t->user_id, '2026-06-01', '2026-06-07', status: 'scheduled');

        expect($result)->toHaveCount(1);
        expect($result->first()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('returns only the matching patient when patientId filter is set', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        repoMakeAppt($t, $p1, ['date' => '2026-06-01']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-02', 'time' => '11:00:00']);

        $result = $this->repo->getForRange($t->user_id, '2026-06-01', '2026-06-07', patientId: $p1->id);

        expect($result)->toHaveCount(1);
        expect($result->first()->patient_id)->toBe($p1->id);
    });

    it('returns only the matching location_type when locationType filter is set', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00', 'location_type' => 'clinic']);
        repoMakeAppt($t, $p, ['date' => '2026-06-02', 'time' => '09:00:00', 'location_type' => 'private']);

        $result = $this->repo->getForRange($t->user_id, '2026-06-01', '2026-06-07', locationType: 'private');

        expect($result)->toHaveCount(1);
        expect($result->first()->location_type)->toBe(\App\Domains\Appointments\Enums\AppointmentLocationType::Private);
    });

    it('applies status and locationType filters together', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, [
            'date' => '2026-06-01',
            'time' => '09:00:00',
            'status' => 'scheduled',
            'location_type' => 'clinic',
        ]);
        repoMakeAppt($t, $p, [
            'date' => '2026-06-02',
            'time' => '09:00:00',
            'status' => 'scheduled',
            'location_type' => 'private',
        ]);
        repoMakeAppt($t, $p, [
            'date' => '2026-06-03',
            'time' => '09:00:00',
            'status' => 'completed',
            'location_type' => 'clinic',
        ]);

        $result = $this->repo->getForRange(
            $t->user_id,
            '2026-06-01',
            '2026-06-07',
            status: 'scheduled',
            locationType: 'clinic',
        );

        expect($result)->toHaveCount(1);
        expect($result->first()->status)->toBe(AppointmentStatus::Scheduled);
        expect($result->first()->location_type)->toBe(\App\Domains\Appointments\Enums\AppointmentLocationType::Clinic);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Status + patient filter on getForMonth
// ═════════════════════════════════════════════════════════════════════════════

describe('getForMonth with filters', function () {

    it('returns only the matching status groups when status filter is set', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        repoMakeAppt($t, $p, ['date' => '2026-06-05', 'time' => '09:00:00', 'status' => 'scheduled']);
        repoMakeAppt($t, $p, ['date' => '2026-06-05', 'time' => '10:00:00', 'status' => 'completed']);
        repoMakeAppt($t, $p, ['date' => '2026-06-10', 'time' => '09:00:00', 'status' => 'scheduled']);

        $result = $this->repo->getForMonth($t->user_id, 2026, 6, status: 'scheduled');

        expect($result)->toHaveCount(2);
        foreach ($result as $row) {
            expect($row->status)->toBe(AppointmentStatus::Scheduled);
        }
    });

    it('returns only the matching patient when patientId filter is set', function () {
        [$t] = repoMakeTherapist();
        $p1 = repoMakePatient($t);
        $p2 = repoMakePatient($t);

        repoMakeAppt($t, $p1, ['date' => '2026-06-05', 'time' => '09:00:00']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-05', 'time' => '10:00:00']);
        repoMakeAppt($t, $p2, ['date' => '2026-06-10', 'time' => '09:00:00']);

        $result = $this->repo->getForMonth($t->user_id, 2026, 6, patientId: $p1->id);

        expect($result)->toHaveCount(1);
        expect((int) $result->sum('total'))->toBe(1);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// No unique-slot constraint
// ═════════════════════════════════════════════════════════════════════════════

it('two appointments at the same time slot are both returned (no unique constraint)', function () {
    [$t] = repoMakeTherapist();
    $p1 = repoMakePatient($t);
    $p2 = repoMakePatient($t);

    repoMakeAppt($t, $p1, ['date' => '2026-06-15', 'time' => '10:00:00']);
    repoMakeAppt($t, $p2, ['date' => '2026-06-15', 'time' => '10:00:00']);

    $result = $this->repo->getForDate($t->user_id, '2026-06-15');

    expect($result)->toHaveCount(2);
});

// ═════════════════════════════════════════════════════════════════════════════
// visitNumberFor
// ═════════════════════════════════════════════════════════════════════════════

describe('visitNumberFor', function () {

    it('returns ordinal matching per-row count semantics', function () {
        [$t] = repoMakeTherapist();
        $p = repoMakePatient($t);

        $first = repoMakeAppt($t, $p, ['date' => '2026-06-01', 'time' => '09:00:00']);
        $cancelled = repoMakeAppt($t, $p, [
            'date' => '2026-06-02',
            'time' => '09:00:00',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        $third = repoMakeAppt($t, $p, ['date' => '2026-06-03', 'time' => '09:00:00']);

        expect($this->repo->visitNumberFor($t->user_id, (int) $first->id, (int) $p->id))->toBe(1);
        expect($this->repo->visitNumberFor($t->user_id, (int) $cancelled->id, (int) $p->id))->toBe(1);
        expect($this->repo->visitNumberFor($t->user_id, (int) $third->id, (int) $p->id))->toBe(2);
        expect($this->repo->visitNumberFor($t->user_id, (int) $third->id, null))->toBe(0);
    });
});

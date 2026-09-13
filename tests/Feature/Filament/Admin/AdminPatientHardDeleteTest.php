<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Actions\Admin\HardDeletePatientAction;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminPatientModal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

describe('admin patient hard delete — impact summary', function (): void {
    it('counts records across every therapist relationship for the user', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();
        $patient = makePatient((int) $therapistA->user_id);
        $secondRow = Patient::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);

        $injuryA = Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistA->user_id,
        ]);
        $injuryB = Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);
        WorkoutSession::factory()->create(['injury_id' => $injuryA->id, 'therapist_id' => (int) $therapistA->user_id]);
        WorkoutSession::factory()->count(2)->create(['injury_id' => $injuryB->id, 'therapist_id' => (int) $therapistB->user_id]);

        PatientDocument::query()->create([
            'user_id' => $patient->user_id,
            'uploaded_by' => (int) $therapistA->user_id,
            'file_path' => 'patients/'.$patient->user_id.'/note.pdf',
            'file_name' => 'note.pdf',
            'file_type' => 'pdf',
        ]);

        AppointmentSchedule::factory()->create([
            'therapist_id' => (int) $therapistA->user_id,
            'patient_id' => $patient->id,
        ]);
        AppointmentSchedule::factory()->create([
            'therapist_id' => (int) $therapistB->user_id,
            'patient_id' => $secondRow->id,
        ]);

        DB::table('medical_history')->insert([
            'user_id' => $patient->user_id,
            'chronic_disease' => 'Asthma',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);

        $summary = app(\App\Domains\Patients\Services\AdminPatientService::class)
            ->describeHardDeleteImpact($patient->id);

        expect($summary->relationshipCount)->toBe(2)
            ->and($summary->injuries)->toBe(2)
            ->and($summary->sessions)->toBe(3)
            ->and($summary->patientDocuments)->toBe(1)
            ->and($summary->appointmentSchedules)->toBe(2)
            ->and($summary->hasClinicalHistory())->toBeTrue();
    });
});

describe('admin patient hard delete — full account wipe', function (): void {
    it('permanently deletes the account, cascading patients rows across every relationship', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();
        $patient = makePatient((int) $therapistA->user_id);
        $secondRow = Patient::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);
        $userId = (int) $patient->user_id;

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('openHardDeleteModal', EncryptedId::encode($patient->id), 'Test Patient', 'Therapist A')
            ->set('hardDeleteConfirmText', 'DELETE')
            ->call('confirmHardDelete')
            ->assertNotified('Patient permanently deleted');

        expect(User::query()->find($userId))->toBeNull()
            ->and(Patient::withTrashed()->find($patient->id))->toBeNull()
            ->and(Patient::withTrashed()->find($secondRow->id))->toBeNull();
    });

    it('deletes appointment_schedules and form_entries rows outright rather than nulling them', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);

        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => (int) $therapist->user_id,
            'patient_id' => $patient->id,
        ]);
        $formEntry = FormEntry::query()->create([
            'patient_user_id' => $patient->user_id,
            'therapist_id' => (int) $therapist->user_id,
            'assigned_at' => now(),
            'filled_at' => now(),
        ]);

        $this->actingAs($admin);

        app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

        expect(DB::table('appointment_schedules')->where('id', $appointment->id)->exists())->toBeFalse()
            ->and(DB::table('form_entries')->where('id', $formEntry->id)->exists())->toBeFalse();
    });

    it('leaves a shared exercise and its documents untouched when another patient still uses it', function (): void {
        Storage::fake('r2');

        $admin = User::factory()->admin()->create();
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();
        $patient = makePatient((int) $therapistA->user_id);
        $otherPatient = makePatient((int) $therapistB->user_id);

        $injury = Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistA->user_id,
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => (int) $therapistA->user_id,
        ]);

        $otherInjury = Injury::factory()->create([
            'user_id' => $otherPatient->user_id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);
        $otherSession = WorkoutSession::factory()->create([
            'injury_id' => $otherInjury->id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);

        $exercise = Exercise::query()->create([
            'user_id' => (int) $therapistA->user_id,
            'name' => 'Shared Exercise',
            'is_default' => false,
            'is_active' => true,
        ]);

        SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $exercise->id]);
        SessionExercise::query()->create(['session_id' => $otherSession->id, 'exercise_id' => $exercise->id]);

        $exercisePath = 'exercises/'.$therapistA->user_id.'/shared.pdf';
        Storage::disk('r2')->put($exercisePath, 'shared-content', 'private');

        $exerciseDocument = ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'uploaded_by' => (int) $therapistA->user_id,
            'file_path' => $exercisePath,
            'file_name' => 'shared.pdf',
            'file_type' => 'pdf',
            'category' => 'pdf',
        ]);

        $this->actingAs($admin);

        $summary = app(\App\Domains\Patients\Services\AdminPatientService::class)
            ->describeHardDeleteImpact($patient->id);

        expect($summary->exerciseDocuments)->toBe(1);

        app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

        expect(Exercise::query()->find($exercise->id))->not->toBeNull()
            ->and(ExerciseDocument::query()->find($exerciseDocument->id))->not->toBeNull();

        Storage::disk('r2')->assertExists($exercisePath);
    });

    it('flags guardian-of-others in the summary, distinguishing sole guardianship, and cascades the links on delete', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);

        $dependentSole = makePatient((int) $therapist->user_id);
        $dependentShared = makePatient((int) $therapist->user_id);
        $otherGuardian = User::factory()->patient()->create();

        $soleLink = GuardianPatient::query()->create([
            'guardian_user_id' => $patient->user_id,
            'patient_id' => $dependentSole->id,
            'relationship' => 'mother',
        ]);
        $sharedLink = GuardianPatient::query()->create([
            'guardian_user_id' => $patient->user_id,
            'patient_id' => $dependentShared->id,
            'relationship' => 'mother',
        ]);
        GuardianPatient::query()->create([
            'guardian_user_id' => $otherGuardian->id,
            'patient_id' => $dependentShared->id,
            'relationship' => 'father',
        ]);

        $this->actingAs($admin);

        $summary = app(\App\Domains\Patients\Services\AdminPatientService::class)
            ->describeHardDeleteImpact($patient->id);

        expect($summary->guardianOfOthersCount)->toBe(2)
            ->and($summary->soleGuardianOfOthersCount)->toBe(1)
            ->and($summary->isGuardianOfOthers())->toBeTrue();

        $notificationCountBefore = Notification::query()->count();

        app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

        expect(GuardianPatient::query()->find($soleLink->id))->toBeNull()
            ->and(GuardianPatient::query()->find($sharedLink->id))->toBeNull()
            ->and(Patient::withTrashed()->find($dependentSole->id))->not->toBeNull()
            ->and(Patient::withTrashed()->find($dependentShared->id))->not->toBeNull()
            ->and(Notification::query()->count())->toBe($notificationCountBefore);
    });

    it('requires guardian acknowledgment before the confirm button is usable when this user guards others', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $dependent = makePatient((int) $therapist->user_id);

        GuardianPatient::query()->create([
            'guardian_user_id' => $patient->user_id,
            'patient_id' => $dependent->id,
            'relationship' => 'mother',
        ]);

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('openHardDeleteModal', EncryptedId::encode($patient->id), 'Test Patient')
            ->assertSet('hardDeleteRequiresGuardianAck', true)
            ->set('hardDeleteConfirmText', 'DELETE')
            ->call('confirmHardDelete');

        expect(User::query()->find($patient->user_id))->not->toBeNull();

        Livewire::test(AdminPatientModal::class)
            ->call('openHardDeleteModal', EncryptedId::encode($patient->id), 'Test Patient')
            ->set('hardDeleteConfirmText', 'DELETE')
            ->set('hardDeleteGuardianAcknowledged', true)
            ->call('confirmHardDelete')
            ->assertNotified('Patient permanently deleted');

        expect(User::query()->find($patient->user_id))->toBeNull();
    });

    it('writes a patient.hard_deleted audit log with the full summary embedded, since the entity is gone after commit', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $userId = (int) $patient->user_id;

        Injury::factory()->create(['user_id' => $userId, 'therapist_id' => (int) $therapist->user_id]);

        $this->actingAs($admin);

        app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

        $log = DB::table('audit_logs')
            ->where('action', 'patient.hard_deleted')
            ->where('entity_id', $userId)
            ->first();

        expect($log)->not->toBeNull();

        $newValues = json_decode((string) $log->new_values, true);

        expect((int) $log->user_id)->toBe((int) $admin->id)
            ->and($newValues['injuries'])->toBe(1)
            ->and($newValues['relationship_count'])->toBe(1)
            ->and(User::query()->find($userId))->toBeNull();
    });

    it('removes every R2-referenced document across all relationships, but never touches shared exercise documents', function (): void {
        Storage::fake('r2');

        $admin = User::factory()->admin()->create();
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();
        $patient = makePatient((int) $therapistA->user_id);
        Patient::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => (int) $therapistB->user_id,
        ]);

        $injuryA = Injury::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => (int) $therapistA->user_id]);
        $injuryB = Injury::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => (int) $therapistB->user_id]);
        $sessionA = WorkoutSession::factory()->create(['injury_id' => $injuryA->id, 'therapist_id' => (int) $therapistA->user_id]);

        $paths = [
            'patient' => 'patients/'.$patient->user_id.'/cascade.pdf',
            'injuryA' => 'injuries/'.$therapistA->user_id.'/a.pdf',
            'injuryB' => 'injuries/'.$therapistB->user_id.'/b.pdf',
            'session' => 'sessions/'.$therapistA->user_id.'/a.pdf',
        ];

        foreach ($paths as $path) {
            Storage::disk('r2')->put($path, 'content', 'private');
        }

        $patientDocument = PatientDocument::query()->create([
            'user_id' => $patient->user_id,
            'uploaded_by' => (int) $therapistA->user_id,
            'file_path' => $paths['patient'],
            'file_name' => 'cascade.pdf',
            'file_type' => 'pdf',
        ]);
        $injuryDocumentA = \App\Domains\Injuries\Models\InjuryDocument::query()->create([
            'injury_id' => $injuryA->id,
            'uploaded_by' => (int) $therapistA->user_id,
            'file_path' => $paths['injuryA'],
            'file_name' => 'a.pdf',
            'file_type' => 'pdf',
        ]);
        $injuryDocumentB = \App\Domains\Injuries\Models\InjuryDocument::query()->create([
            'injury_id' => $injuryB->id,
            'uploaded_by' => (int) $therapistB->user_id,
            'file_path' => $paths['injuryB'],
            'file_name' => 'b.pdf',
            'file_type' => 'pdf',
        ]);
        $sessionDocument = \App\Domains\Sessions\Models\SessionDocument::query()->create([
            'session_id' => $sessionA->id,
            'uploaded_by' => (int) $therapistA->user_id,
            'file_url' => $paths['session'],
            'file_type' => 'pdf',
        ]);

        $this->actingAs($admin);

        app(HardDeletePatientAction::class)->execute($patient->id, (int) $admin->id);

        expect(PatientDocument::query()->find($patientDocument->id))->toBeNull()
            ->and(\App\Domains\Injuries\Models\InjuryDocument::query()->find($injuryDocumentA->id))->toBeNull()
            ->and(\App\Domains\Injuries\Models\InjuryDocument::query()->find($injuryDocumentB->id))->toBeNull()
            ->and(\App\Domains\Sessions\Models\SessionDocument::query()->find($sessionDocument->id))->toBeNull();

        foreach ($paths as $path) {
            Storage::disk('r2')->assertMissing($path);
        }
    });

    it('returns a clean error on a concurrent second hard-delete attempt', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $patientId = (int) $patient->id;

        $this->actingAs($admin);

        app(HardDeletePatientAction::class)->execute($patientId, (int) $admin->id);

        expect(Patient::withTrashed()->find($patientId))->toBeNull();

        expect(fn () => app(HardDeletePatientAction::class)->execute($patientId, (int) $admin->id))
            ->toThrow(DomainException::class, 'This patient could not be found or has already been deleted.');
    });
});

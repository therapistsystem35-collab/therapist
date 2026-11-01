<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\IncomeStatementTransactionsTable;
use App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab;
use App\Filament\Physio\Livewire\PhysioSettingsLocationsTab;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionAssignedTemplates;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use App\Filament\Physio\Patients\Livewire\SessionPaymentModal;
use App\Filament\Physio\Patients\Livewire\SessionTreatmentSection;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

function crossTenantIdorPhysio(string $emailPrefix): array
{
    $user = User::factory()->therapist()->create([
        'email' => $emailPrefix.'-'.uniqid().'@theralink.test',
    ]);

    $profile = TherapistProfile::factory()
        ->physicalTherapist()
        ->withDefaultLocation()
        ->create(['user_id' => $user->id]);

    return [$user, $profile];
}

function crossTenantIdorPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

// ─────────────────────────────────────────────────────────────────────────────
// Appointments IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Appointments cross-tenant IDOR protection', function (): void {
    it('prevents an intruder from mutating or deleting another therapists appointment via detail actions', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-appt');
        [$intruder] = crossTenantIdorPhysio('intruder-appt');

        $patient = crossTenantIdorPatient($owner);
        $appt = AppointmentSchedule::create([
            'therapist_id' => $owner->id,
            'patient_id' => $patient->id,
            'date' => '2026-06-20',
            'time' => '10:00:00',
            'duration' => 60,
            'status' => AppointmentStatus::Scheduled,
            'type' => AppointmentType::Initial,
            'location_type' => AppointmentLocationType::Clinic,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(Appointments::class);

        // Try complete
        $test->call('completeAppointment', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try cancel
        $test->call('cancelAppointment', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try mark no-show
        $test->call('markNoShow', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try delete
        $test->call('deleteAppointment', $appt->id);
        expect(AppointmentSchedule::find($appt->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $appt))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $appt))->toBeTrue();
    });

    it('prevents an intruder from drag-rescheduling or resizing another therapists appointment from calendar', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-drag');
        [$intruder] = crossTenantIdorPhysio('intruder-drag');

        $patient = crossTenantIdorPatient($owner);
        $appt = AppointmentSchedule::create([
            'therapist_id' => $owner->id,
            'patient_id' => $patient->id,
            'date' => '2026-06-20',
            'time' => '10:00:00',
            'duration' => 60,
            'status' => AppointmentStatus::Scheduled,
            'type' => AppointmentType::Initial,
            'location_type' => AppointmentLocationType::Clinic,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(Appointments::class);

        $rescheduled = $test->instance()->rescheduleFromCalendar($appt->id, '2026-06-25', '14:00');
        expect($rescheduled)->toBeFalse()
            ->and($appt->fresh()->date->format('Y-m-d'))->toBe('2026-06-20');

        $resized = $test->instance()->resizeFromCalendar($appt->id, '2026-06-25', '14:00', 90);
        expect($resized)->toBeFalse()
            ->and($appt->fresh()->duration)->toBe(60);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Finance IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Finance cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from editing or deleting another therapists transaction', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-tx');
        [$intruder] = crossTenantIdorPhysio('intruder-tx');

        $category = TransactionCategory::create([
            'therapist_id' => $owner->id,
            'type' => 'income',
            'name' => 'Owner Fee',
        ]);

        $tx = Transaction::create([
            'therapist_id' => $owner->id,
            'transaction_category_id' => $category->id,
            'type' => 'income',
            'description' => 'Original Fee',
            'amount' => '150.00',
            'transaction_date' => '2026-06-15',
        ]);

        $this->actingAs($intruder);

        // Edit transaction fails with 403
        Livewire::test(IncomeStatementTransactionsTable::class)
            ->call('submitEditTransactionFromClient', $tx->id, [
                'type' => 'income',
                'transactionCategoryId' => (string) $category->id,
                'description' => 'Hacked',
                'amount' => '999.00',
                'transactionDate' => '2026-06-16',
            ])
            ->assertForbidden();

        expect($tx->fresh()->amount)->toBe('150.00');

        // Delete transaction fails with 403
        Livewire::test(IncomeStatementTransactionsTable::class)
            ->call('openDeleteModal', $tx->id)
            ->call('deleteTransaction')
            ->assertForbidden();

        expect(Transaction::find($tx->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $tx))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $tx))->toBeTrue();
    });

    it('forbids an intruder from updating or deleting another therapists custom category', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-cat');
        [$intruder] = crossTenantIdorPhysio('intruder-cat');

        $category = TransactionCategory::create([
            'therapist_id' => $owner->id,
            'type' => 'expense',
            'name' => 'Owner Custom Expense',
        ]);

        $this->actingAs($intruder);

        // Update category fails with 403
        Livewire::test(PhysioSettingsCategoriesTab::class)
            ->call('setCategoryFilterType', 'expense')
            ->set('categoryFormData', [
                'id' => $category->id,
                'name' => 'Intruder Expense Rename',
                'type' => 'expense',
            ])
            ->call('saveCategoryForm')
            ->assertForbidden();

        expect($category->fresh()->name)->toBe('Owner Custom Expense');

        // Delete category fails with 403
        Livewire::test(PhysioSettingsCategoriesTab::class)
            ->call('setCategoryFilterType', 'expense')
            ->call('deleteCustomCategory', $category->id)
            ->assertForbidden();

        expect(TransactionCategory::find($category->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $category))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $category))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Cases & Sessions IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Cases and Sessions cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from mounting case detail or session panel for another therapists patient', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-case');
        [$intruder] = crossTenantIdorPhysio('intruder-case');

        $patient = crossTenantIdorPatient($owner);
        $case = Injury::factory()->forPatient($patient)->create([
            'therapist_id' => $owner->id,
            'title' => 'Anterior Cruciate Ligament Sprain',
        ]);

        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $owner->id,
            'session_date' => '2026-06-10',
            'duration_minutes' => 45,
            'pain_level_before' => 6,
            'pain_level_after' => 3,
        ]);

        $this->actingAs($intruder);

        // PatientCaseDetail mount forbidden
        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode($patient->id),
            'case_id' => EncryptedId::encode($case->id),
        ])->test(PatientCaseDetail::class)->assertForbidden();

        // CaseSessionPanel mount forbidden
        Livewire::test(CaseSessionPanel::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionPaymentModal mount forbidden
        Livewire::test(SessionPaymentModal::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionExerciseLogModal mount forbidden
        Livewire::test(SessionExerciseLogModal::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionTreatmentSection mount forbidden
        Livewire::test(SessionTreatmentSection::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionAssignedTemplates mount forbidden
        Livewire::test(SessionAssignedTemplates::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('close', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('reopen', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('view', $session))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $session))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $session))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Medical History IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Medical History cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from mounting medical history for another therapists patient', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-med');
        [$intruder] = crossTenantIdorPhysio('intruder-med');

        $patient = crossTenantIdorPatient($owner);

        $this->actingAs($intruder);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientMedicalHistory::class)
            ->assertForbidden();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('unlink', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $patient))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Settings & Clinic Locations IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Settings and Locations cross-tenant IDOR protection', function (): void {
    it('prevents an intruder from updating or deleting another therapists clinic location', function (): void {
        [$owner, $ownerProfile] = crossTenantIdorPhysio('owner-loc');
        [$intruder] = crossTenantIdorPhysio('intruder-loc');

        $location = TherapistLocation::create([
            'therapist_profile_id' => $ownerProfile->id,
            'name' => 'Owner Private Clinic',
            'address' => '100 Medical Blvd',
            'phone' => '+9611234567',
            'is_default' => false,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(PhysioSettingsLocationsTab::class);

        // Calling deleteLocation fails to find and does not delete
        $test->call('deleteLocation', $location->id, app(TherapistLocationService::class));
        expect(TherapistLocation::find($location->id))->not->toBeNull();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $ownerProfile))->toBeTrue();
    });
});

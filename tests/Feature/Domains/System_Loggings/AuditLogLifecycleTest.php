<?php

declare(strict_types=1);

use App\Console\Commands\ReconcileStorageUsage;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\DeactivatePatientAction;
use App\Domains\Patients\Actions\Patient\ReactivatePatientAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Actions\UpdateGeneralSettingsAction;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ActivityLogs;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('writes patient.created from therapist-side patient creation', function (): void {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Audit',
        middleName: null,
        lastName: 'Patient',
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96171111111',
    );

    $patient = app(CreatePatientAction::class)->execute($data);

    $log = AuditLog::query()
        ->where('action', 'patient.created')
        ->where('entity_type', Patient::class)
        ->where('entity_id', $patient->id)
        ->sole();

    expect($log->new_values)->toMatchArray([
        'file_no' => $patient->file_no,
        'therapist_profile_id' => (int) $therapist->id,
    ]);
});

it('writes patient.created from admin-side patient creation', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();
    $this->actingAs($admin);

    app(AdminCreatePatientAction::class)->execute(new AdminCreatePatientData(
        phone: '+96172222222',
        firstName: 'Admin',
        lastName: 'Created',
        middleName: null,
        dateOfBirth: '1991-06-15',
        gender: 'female',
        email: null,
        therapistProfileId: (int) $therapist->id,
        existingUserId: null,
    ));

    $patient = Patient::query()
        ->where('therapist_id', $therapist->id)
        ->whereHas('user', fn ($q) => $q->where('first_name', 'Admin'))
        ->first();

    expect($patient)->not->toBeNull();

    $log = AuditLog::query()
        ->where('action', 'patient.created')
        ->where('entity_id', $patient->id)
        ->sole();

    expect($log->user_id)->toBe($admin->id)
        ->and($log->new_values['therapist_profile_id'])->toBe((int) $therapist->id);
});

it('writes patient.deactivated and patient.reactivated once per action', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(DeactivatePatientAction::class)->execute($patient->id, (int) $therapist->id);

    expect(AuditLog::query()->where('action', 'patient.deactivated')->count())->toBe(1);

    app(ReactivatePatientAction::class)->execute($patient->id, (int) $therapist->id);

    expect(AuditLog::query()->where('action', 'patient.reactivated')->count())->toBe(1);
});

it('writes patient.unlinked with therapist metadata', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    app(UnlinkPatientFromTherapistAction::class)->execute($patient->id, (int) $therapist->user_id);

    $log = AuditLog::query()
        ->where('action', 'patient.unlinked')
        ->where('entity_id', $patient->id)
        ->sole();

    expect($log->old_values)->toMatchArray([
        'patient_id' => $patient->id,
        'user_id' => (int) $patient->user_id,
    ])->and($log->new_values)->toMatchArray([
        'outcome' => 'soft_deleted',
        'therapist_profile_id' => (int) $therapist->id,
    ]);
});

it('writes therapist.created without password in metadata', function (): void {
    $plan = SubscriptionPlan::factory()->create();
    $password = 'SuperSecretTherapistPass!';

    $dto = new CreateTherapistDTO(
        firstName: 'Audit',
        middleName: null,
        lastName: 'Therapist',
        email: 'audit.therapist@example.com',
        password: $password,
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LIC-AUDIT',
        phone: '+96173333333',
        dateOfBirth: '1985-04-04',
        clinicAddress: 'Clinic',
        planId: (int) $plan->id,
        durationMonths: 2,
    );

    $profile = app(CreateTherapistAction::class)->execute($dto);

    $log = AuditLog::query()
        ->where('action', 'therapist.created')
        ->where('entity_id', $profile->id)
        ->sole();

    $serialized = json_encode([
        $log->new_values,
        $log->old_values,
    ], JSON_THROW_ON_ERROR);

    expect($serialized)->not->toContain($password)
        ->and($log->new_values)->toMatchArray([
            'type' => TherapistType::PhysicalTherapist->value,
            'license_nb' => 'LIC-AUDIT',
        ]);

    $planLog = AuditLog::query()
        ->where('action', 'therapist.plan_changed')
        ->where('entity_id', $profile->id)
        ->sole();

    expect($planLog->old_values)->toBeNull()
        ->and($planLog->new_values['plan_id'])->toBe((int) $plan->id);
});

it('writes therapist.plan_changed when admin edits plan on TherapistDetails path', function (): void {
    $profile = TherapistProfile::factory()->create();
    $planA = SubscriptionPlan::factory()->create(['name' => 'Basic']);
    $planB = SubscriptionPlan::factory()->create(['name' => 'Pro']);

    \App\Domains\Subscriptions\Models\Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $planA->id,
        'status' => 'trial',
        'start_date' => now(),
        'end_date' => now()->addMonth(),
        'renewal_date' => now()->addMonth(),
        'auto_renew' => false,
    ]);

    app(UpdateTherapistAction::class)->execute(
        (int) $profile->id,
        UpdateTherapistDTO::fromArray([
            'plan_id' => $planB->id,
            'duration_months' => 3,
        ]),
    );

    $log = AuditLog::query()
        ->where('action', 'therapist.plan_changed')
        ->where('entity_id', $profile->id)
        ->sole();

    expect($log->old_values)->toMatchArray([
        'plan_id' => (int) $planA->id,
        'plan_name' => 'Basic',
    ])->and($log->new_values)->toMatchArray([
        'plan_id' => (int) $planB->id,
        'plan_name' => 'Pro',
    ]);
});

it('admin setActiveStatus writes patient.deactivated not patient.disabled', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $this->actingAs($admin);

    app(IAdminPatientService::class)->setActiveStatus($patient->id, false);

    expect(AuditLog::query()->where('action', 'patient.deactivated')->where('entity_id', $patient->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'patient.disabled')->exists())->toBeFalse();
});

it('writes therapist.suspended and therapist.reactivated', function (): void {
    $profile = TherapistProfile::factory()->create();

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, false);

    expect(AuditLog::query()->where('action', 'therapist.suspended')->count())->toBe(1);

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, true);

    expect(AuditLog::query()->where('action', 'therapist.reactivated')->count())->toBe(1);
});

it('writes therapist.storage_quota_changed with old and new quota on manual edit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $therapist = TherapistProfile::factory()->create([
        'storage_quota_mb' => 5120,
    ]);

    app(IStorageService::class)->updateQuota(new UpdateStorageQuotaData(
        therapistProfileId: (int) $therapist->id,
        quotaMb: 10240,
    ));

    $log = AuditLog::query()
        ->where('action', 'therapist.storage_quota_changed')
        ->where('entity_id', $therapist->id)
        ->sole();

    expect($log->old_values)->toMatchArray(['quota_mb' => 5120])
        ->and($log->new_values)->toMatchArray(['quota_mb' => 10240]);
});

it('does not write therapist.storage_quota_changed when reconcile storage usage runs', function (): void {
    $therapist = TherapistProfile::factory()->create([
        'storage_used_bytes' => 100,
        'storage_quota_mb' => 5120,
    ]);

    Artisan::call(ReconcileStorageUsage::class);

    expect(AuditLog::query()->where('action', 'therapist.storage_quota_changed')->exists())->toBeFalse();
});

it('writes settings.updated with field diff and skips when nothing changed', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $beforeCount = AuditLog::query()->where('action', 'settings.updated')->count();

    app(UpdateGeneralSettingsAction::class)->execute(new UpdateGeneralSettingsDTO(
        maintenanceMode: false,
    ));

    expect(AuditLog::query()->where('action', 'settings.updated')->count())->toBe($beforeCount);

    app(UpdateGeneralSettingsAction::class)->execute(new UpdateGeneralSettingsDTO(
        maintenanceMode: true,
    ));

    $log = AuditLog::query()
        ->where('action', 'settings.updated')
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values)->toHaveKey('maintenance_mode')
        ->and($log->new_values['maintenance_mode'])->toMatchArray([
            'old' => false,
            'new' => true,
        ]);
});

it('includes new lifecycle actions in the admin logs filter dropdown', function (): void {
    $admin = User::factory()->admin()->create();

    AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'patient.created',
        'entity_type' => Patient::class,
        'entity_id' => 1,
        'old_values' => null,
        'new_values' => ['file_no' => 'P-0001'],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PHPUnit',
    ]);

    $this->actingAs($admin);

    Livewire::test(ActivityLogs::class)
        ->assertSuccessful()
        ->assertSee('Patient created', false);
});

it('filters admin logs by patient.created action type', function (): void {
    $admin = User::factory()->admin()->create();

    AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'patient.created',
        'entity_type' => Patient::class,
        'entity_id' => 99,
        'old_values' => null,
        'new_values' => null,
        'ip_address' => null,
        'user_agent' => null,
    ]);

    AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'therapist.suspended',
        'entity_type' => TherapistProfile::class,
        'entity_id' => 1,
        'old_values' => null,
        'new_values' => null,
        'ip_address' => null,
        'user_agent' => null,
    ]);

    $this->actingAs($admin);

    $html = Livewire::test(ActivityLogs::class)
        ->assertSuccessful()
        ->html();

    expect($html)->toContain('value="patient.created"')
        ->and($html)->toContain('Patient created');
});

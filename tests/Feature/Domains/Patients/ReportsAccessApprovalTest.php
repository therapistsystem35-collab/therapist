<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Reports;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeTherapist(): array
{
    $user = User::factory()->therapist()->create([
        'phone' => fake()->unique()->e164PhoneNumber(),
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makeCreatePatientData(int $therapistUserId, string $phone): CreatePatientData
{
    return new CreatePatientData(
        therapistUserId: $therapistUserId,
        firstName: 'Test',
        middleName: null,
        lastName: 'Patient',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: $phone,
    );
}

function makeAdminCreatePatientData(string $phone, ?int $therapistProfileId): AdminCreatePatientData
{
    return new AdminCreatePatientData(
        phone: $phone,
        firstName: 'Test',
        lastName: 'Patient',
        middleName: null,
        dateOfBirth: '1990-01-01',
        gender: 'male',
        email: null,
        therapistProfileId: $therapistProfileId,
        existingUserId: null,
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Status transitions on creation — therapist path
// ─────────────────────────────────────────────────────────────────────────────

describe('PatientService::createForTherapist — reports_access_status', function (): void {
    it('auto-approves the first therapist relationship', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeTherapist();

        $service = app(IPatientService::class);
        $patient = $service->createForTherapist(
            makeCreatePatientData((int) $therapistUser->id, fake()->unique()->e164PhoneNumber()),
        );

        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_approved')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('sets pending for a second therapist when the patient account is activated', function (): void {
        ['user' => $t1User] = makeTherapist();
        ['user' => $t2User] = makeTherapist();

        $patientPhone1 = fake()->unique()->e164PhoneNumber();

        $service = app(IPatientService::class);

        // First relationship — creates user row with account_claimed_at null by default.
        $first = $service->createForTherapist(
            makeCreatePatientData((int) $t1User->id, $patientPhone1),
        );

        // Simulate patient activating their portal account.
        $first->user?->update(['account_claimed_at' => now()]);

        // Second relationship to a different therapist.
        // The phone is required by the contact-presence guard; when existingUserId
        // is supplied it is only validated, never written to the existing user row.
        $second = $service->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t2User->id,
                firstName: 'Test',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: $patientPhone1,
                email: null,
            ),
            existingUserId: (int) $first->user_id,
        );

        expect($second->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('leaves not_applicable for a second therapist when the patient account is NOT activated', function (): void {
        ['user' => $t1User] = makeTherapist();
        ['user' => $t2User] = makeTherapist();

        $service = app(IPatientService::class);

        $first = $service->createForTherapist(
            makeCreatePatientData((int) $t1User->id, fake()->unique()->e164PhoneNumber()),
        );

        // account_claimed_at stays null (the default on creation).
        expect($first->user?->account_claimed_at)->toBeNull();

        $phone1 = fake()->unique()->e164PhoneNumber();
        $second = $service->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $t2User->id,
                firstName: 'Test',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: $phone1,
                email: null,
            ),
            existingUserId: (int) $first->user_id,
        );

        expect($second->reports_access_status)->toBe(PatientReportsAccessStatus::NotApplicable);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Status transitions on creation — admin path
// ─────────────────────────────────────────────────────────────────────────────

describe('AdminCreatePatientAction — reports_access_status', function (): void {
    it('auto-approves the first therapist relationship via the admin path', function (): void {
        ['profile' => $profile] = makeTherapist();

        $action = app(AdminCreatePatientAction::class);
        $action->execute(
            makeAdminCreatePatientData(fake()->unique()->e164PhoneNumber(), (int) $profile->id),
        );

        $patient = Patient::query()
            ->where('therapist_id', $profile->user_id)
            ->latest('id')
            ->first();

        expect($patient)->not->toBeNull()
            ->and($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_approved')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('sets pending via admin path when second therapist and patient account is activated', function (): void {
        ['profile' => $profile1] = makeTherapist();
        ['profile' => $profile2] = makeTherapist();

        $action = app(AdminCreatePatientAction::class);

        // First relationship.
        $patientUser = $action->execute(
            makeAdminCreatePatientData(fake()->unique()->e164PhoneNumber(), (int) $profile1->id),
        );

        // Activate the patient's account.
        $patientUser->update(['account_claimed_at' => now()]);

        // Second relationship via admin using existingUserId.
        // Phone is required by the contact-presence guard even when reusing an existing user.
        $action->execute(new AdminCreatePatientData(
            phone: fake()->unique()->e164PhoneNumber(),
            firstName: 'Test',
            lastName: 'Patient',
            middleName: null,
            dateOfBirth: '1990-01-01',
            gender: 'male',
            email: null,
            therapistProfileId: (int) $profile2->id,
            existingUserId: (int) $patientUser->id,
        ));

        $secondPatient = Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $profile2->user_id)
            ->first();

        expect($secondPatient)->not->toBeNull()
            ->and($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('leaves not_applicable via admin path when second therapist and patient account NOT activated', function (): void {
        ['profile' => $profile1] = makeTherapist();
        ['profile' => $profile2] = makeTherapist();

        $action = app(AdminCreatePatientAction::class);

        $patientUser = $action->execute(
            makeAdminCreatePatientData(fake()->unique()->e164PhoneNumber(), (int) $profile1->id),
        );

        // account_claimed_at stays null.
        $action->execute(new AdminCreatePatientData(
            phone: fake()->unique()->e164PhoneNumber(),
            firstName: 'Test',
            lastName: 'Patient',
            middleName: null,
            dateOfBirth: '1990-01-01',
            gender: 'male',
            email: null,
            therapistProfileId: (int) $profile2->id,
            existingUserId: (int) $patientUser->id,
        ));

        $secondPatient = Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $profile2->user_id)
            ->first();

        expect($secondPatient)->not->toBeNull()
            ->and($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::NotApplicable);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// IPatientPortalService::approveReportsAccess — state transitions and audit
// ─────────────────────────────────────────────────────────────────────────────

describe('IPatientPortalService::approveReportsAccess', function (): void {
    it('transitions pending → approved and writes an audit event', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        app(IPatientPortalService::class)->approveReportsAccess((int) $patient->id, (int) $patientUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_approved')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('is a no-op when status is already approved — no throw, no second audit row', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        app(IPatientPortalService::class)->approveReportsAccess((int) $patient->id, (int) $patientUser->id);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_approved')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(0);
    });

    it('is a no-op when status is declined', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        app(IPatientPortalService::class)->approveReportsAccess((int) $patient->id, (int) $patientUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_approved')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeFalse();
    });

    it('throws 403 when the userId is neither the patient owner nor a linked guardian', function (): void {
        $patientUser = User::factory()->patient()->create();
        $otherUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        expect(fn () => app(IPatientPortalService::class)->approveReportsAccess((int) $patient->id, (int) $otherUser->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    });

    it('passes the ownership check for a linked guardian', function (): void {
        $patientUser = User::factory()->patient()->create();
        $guardianUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        app(IPatientPortalService::class)->approveReportsAccess((int) $patient->id, (int) $guardianUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// IPatientPortalService::declineReportsAccess — state transitions and audit
// ─────────────────────────────────────────────────────────────────────────────

describe('IPatientPortalService::declineReportsAccess', function (): void {
    it('transitions pending → declined and writes an audit event', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $patientUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('is a no-op when status is already declined — no throw, no second audit row', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $patientUser->id);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_declined')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(0);
    });

    it('is a no-op when status is approved', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $patientUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeFalse();
    });

    it('throws 403 when the userId is neither the patient owner nor a linked guardian', function (): void {
        $patientUser = User::factory()->patient()->create();
        $otherUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        expect(fn () => app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $otherUser->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    });

    it('passes the ownership check for a linked guardian', function (): void {
        $patientUser = User::factory()->patient()->create();
        $guardianUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $guardianUser->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Reports page — pending-approval card UI
// ─────────────────────────────────────────────────────────────────────────────

describe('Reports page — pending-approval card UI', function (): void {
    it('shows a pending card for a pending relationship', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);
        ['profile' => $profile] = makeTherapist();

        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Pending approval')
            ->assertSee('Approve');
    });

    it('does not show a pending card when status is not_applicable', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertDontSee('Pending approval')
            ->assertDontSeeHtml('wire:click="approveAccess');
    });

    it('approve button transitions to approved and card disappears', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Pending approval')
            ->assertSee('Approve')
            ->call('approveAccess', (int) $patient->id)
            ->assertSee('Access approved')
            ->assertDontSee('Pending approval');

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });

    it('decline button transitions to declined and card disappears', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Pending approval')
            ->assertSee('Decline')
            ->call('declineAccess', (int) $patient->id)
            ->assertDontSee('Pending approval')
            ->assertDontSee('Approve');

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });

    it('shows the pending card for a guardian-linked patient', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);
        $guardianUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        // Guardian logs in.
        $this->actingAs($guardianUser);

        Livewire::test(Reports::class)
            ->assertSee('Pending approval')
            ->assertSee('Approve');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Declining does NOT affect dashboard / non-reports data
// ─────────────────────────────────────────────────────────────────────────────

describe('declined status isolation', function (): void {
    it('declined does not change the patients row beyond reports_access_status', function (): void {
        $patientUser = User::factory()->patient()->create();
        ['profile' => $profile] = makeTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
            'is_active' => true,
        ]);

        app(IPatientPortalService::class)->declineReportsAccess((int) $patient->id, (int) $patientUser->id);

        $patient->refresh();

        // Only reports_access_status changed — the patients row stays fully intact.
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined)
            ->and((int) $patient->therapist_id)->toBe((int) $profile->user_id)
            ->and((int) $patient->user_id)->toBe((int) $patientUser->id)
            ->and($patient->deleted_at)->toBeNull();

        // The raw is_active column on the row is still true — declining touches nothing else.
        $rawIsActive = \Illuminate\Support\Facades\DB::table('patients')
            ->where('id', $patient->id)
            ->value('is_active');
        expect((bool) $rawIsActive)->toBeTrue();
    });
});

describe('IPatientPortalService::resendReportsAccessRequest', function (): void {
    it('transitions declined → pending for a claimed patient and notifies them', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeTherapist();
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);

        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $sent = app(IPatientPortalService::class)->resendReportsAccessRequest(
            (int) $patient->id,
            (int) $therapistUser->id,
        );

        $patient->refresh();

        expect($sent)->toBeTrue()
            ->and($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending)
            ->and($patient->pending_since)->not->toBeNull();

        expect(\App\Domains\Notifications\Models\Notification::query()
            ->where('to_user_id', $patientUser->id)
            ->where('type', 'reports_access_request')
            ->exists()
        )->toBeTrue();
    });

    it('returns false when status is not declined', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeTherapist();
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);

        $patient = Patient::factory()->create([
            'user_id'               => $patientUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $sent = app(IPatientPortalService::class)->resendReportsAccessRequest(
            (int) $patient->id,
            (int) $therapistUser->id,
        );

        expect($sent)->toBeFalse();
    });
});

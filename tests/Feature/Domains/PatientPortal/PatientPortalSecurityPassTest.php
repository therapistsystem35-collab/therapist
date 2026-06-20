<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\SmsMessageData;
use App\Domains\Automation\Interface\Channels\ISmsChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Patient\Pages\Profile;
use App\Filament\Patient\Pages\Dashboard;
use App\Filament\Patient\Pages\Reports;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function securityTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function securityFutureAppointment(int $patientId, int $therapistProfileId): AppointmentSchedule
{
    return AppointmentSchedule::create([
        'therapist_id' => $therapistProfileId,
        'patient_id'   => $patientId,
        'date'         => now()->addDays(3)->toDateString(),
        'time'         => '10:00:00',
        'duration'     => 60,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => AppointmentStatus::Scheduled->value,
    ]);
}

function createGuardianLinkedChildViaService(array $overrides = []): array
{
    ['user' => $therapistUser, 'profile' => $profile] = securityTherapist();

    $activationUrl = null;

    $mockChannel = new class ($activationUrl) implements ISmsChannel {
        public function __construct(private mixed &$capturedUrl) {}

        public function send(SmsMessageData $data): void
        {
            if (preg_match('#(https?://[^\s]+/activate/[A-Za-z0-9]+)#', $data->body, $matches) === 1) {
                $this->capturedUrl = $matches[1];
            }
        }
    };

    test()->instance(ISmsChannel::class, $mockChannel);

    $guardianOverrides = guardianPatientData((int) $therapistUser->id, $overrides);
    $guardianPhone = (string) ($guardianOverrides['guardianPhone'] ?? '+96178111111');

    $data = therapistCreatePatientData(
        (int) $therapistUser->id,
        $guardianOverrides,
    );

    $patient = app(IPatientService::class)->createForTherapist($data, (int) $profile->id);

    app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
        patientId: (int) $patient->id,
        phone: $guardianPhone,
        actorUserId: (int) $therapistUser->id,
    ));

    $guardianLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
    $guardianUser = User::query()->findOrFail($guardianLink->guardian_user_id);

    return [
        'patient' => $patient,
        'childUser' => $patient->user,
        'guardianUser' => $guardianUser,
        'profile' => $profile,
        'activationUrl' => $activationUrl,
    ];
}

function activateGuardianFromCapturedUrl(string $activationUrl, string $password = 'GuardianPass1!'): void
{
    $token = (string) str($activationUrl)->afterLast('/activate/');

    test()->post('/activate/'.$token, [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertRedirect('/login');
}

function crossGuardianScenario(): array
{
    ['user' => $therapistA, 'profile' => $profileA] = securityTherapist();
    ['user' => $therapistB, 'profile' => $profileB] = securityTherapist();

    $childA = User::factory()->patient()->create(['phone' => null, 'first_name' => 'ChildA']);
    $childB = User::factory()->patient()->create(['phone' => null, 'first_name' => 'ChildB']);

    $guardianA = User::factory()->patient()->create(['phone' => '+96171111111', 'is_active' => true]);
    $guardianB = User::factory()->patient()->create(['phone' => '+96172222222', 'is_active' => true]);

    $patientA = Patient::factory()->create([
        'user_id' => $childA->id,
        'therapist_id' => $profileA->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => now(),
    ]);

    $patientB = Patient::factory()->create([
        'user_id' => $childB->id,
        'therapist_id' => $profileB->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => now(),
    ]);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianA->id,
        'patient_id' => $patientA->id,
    ]);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianB->id,
        'patient_id' => $patientB->id,
    ]);

    securityFutureAppointment((int) $patientA->id, (int) $profileA->id);
    securityFutureAppointment((int) $patientB->id, (int) $profileB->id);

    return compact('guardianA', 'guardianB', 'patientA', 'patientB', 'childA', 'childB');
}

// ─────────────────────────────────────────────────────────────────────────────
// §1 — Guardian-only login through real /login flow
// ─────────────────────────────────────────────────────────────────────────────

describe('§1 guardian-only login via /login', function (): void {
    it('allows a guardian-only user to log in after activating via the SMS link', function (): void {
        $context = createGuardianLinkedChildViaService([
            'guardianPhone' => '+96179998888',
        ]);

        expect($context['activationUrl'])->not->toBeNull()
            ->and(Patient::query()->where('user_id', $context['guardianUser']->id)->exists())->toBeFalse();

        activateGuardianFromCapturedUrl($context['activationUrl']);

        $response = $this->post('/login', [
            'email' => '+96179998888',
            'password' => 'GuardianPass1!',
        ]);

        $response->assertRedirect('/patient-dashboard');
        $this->assertAuthenticatedAs($context['guardianUser']);
    });

    it('redirects a guardian-only user to the patient dashboard after login', function (): void {
        $context = createGuardianLinkedChildViaService([
            'guardianPhone' => '+96178887777',
        ]);

        activateGuardianFromCapturedUrl($context['activationUrl']);

        $this->post('/login', [
            'email' => '+96178887777',
            'password' => 'GuardianPass1!',
        ])->assertRedirect('/patient-dashboard');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// §2 — Ownership inventory re-verification
// ─────────────────────────────────────────────────────────────────────────────

describe('§2 Profile savePassword operates only on auth user', function (): void {
    it('does not accept a user id parameter and only updates the authenticated user password', function (): void {
        $actor = User::factory()->patient()->create([
            'password' => bcrypt('current-pass'),
            'is_temporary_password' => true,
        ]);
        $other = User::factory()->patient()->create([
            'password' => bcrypt('other-pass'),
            'is_temporary_password' => true,
        ]);
        $otherOriginal = $other->password;

        $this->actingAs($actor);

        Livewire::test(Profile::class)
            ->set('currentPassword', 'current-pass')
            ->set('newPassword', 'NewSecurePass1!')
            ->set('newPasswordConfirmation', 'NewSecurePass1!')
            ->call('savePassword')
            ->assertHasNoErrors();

        $actor->refresh();
        $other->refresh();

        expect(Hash::check('NewSecurePass1!', (string) $actor->password))->toBeTrue()
            ->and($other->password)->toBe($otherOriginal);
    });
});

describe('§2 admin portal activation send rejects non-admin callers', function (): void {
    it('blocks a patient from calling sendActivationLink on PatientDetail', function (): void {
        ['patient' => $patient, 'guardianUser' => $patientUser] = createGuardianLinkedChildViaService();
        $encryptedId = EncryptedId::encode((int) $patient->id);

        $this->actingAs($patientUser);

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', '+96171111111')
            ->call('sendActivationLink')
            ->assertForbidden();
    });

    it('allows admin sendActivationLink through the Livewire page', function (): void {
        ['patient' => $patient, 'guardianUser' => $patientUser] = createGuardianLinkedChildViaService();
        $admin = User::factory()->admin()->create();
        $encryptedId = EncryptedId::encode((int) $patient->id);

        $this->actingAs($admin);
        $this->mock(\App\Domains\Automation\Interface\Services\INotificationDispatcher::class)
            ->shouldReceive('sendActivationSms')
            ->once();

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone)
            ->call('sendActivationLink')
            ->assertHasNoErrors();
    });
});

describe('§2 GuardianService is not exposed via patient-portal HTTP', function (): void {
    it('has no patient-portal page method that invokes IGuardianService', function (): void {
        $patientPortalClasses = [
            Dashboard::class,
            Reports::class,
            Profile::class,
        ];

        foreach ($patientPortalClasses as $class) {
            $source = (string) file_get_contents(
                (new ReflectionClass($class))->getFileName(),
            );

            expect($source)->not->toContain('IGuardianService')
                ->and($source)->not->toContain('GuardianService')
                ->and($source)->not->toContain('linkGuardianToPatient')
                ->and($source)->not->toContain('resolveOrCreateGuardian');
        }
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// §3 — Cross-guardian isolation
// ─────────────────────────────────────────────────────────────────────────────

describe('§3 cross-guardian isolation', function (): void {
    it('prevents Guardian A from reading Guardian B patient appointment data', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        $result = Livewire::test(Dashboard::class)
            ->instance()
            ->nextAppointmentForPatient((int) $patientB->id);

        expect($result)->toBeNull();
    });

    it('prevents Guardian A from selecting Guardian B patient on the dashboard', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        Livewire::test(Dashboard::class)
            ->call('selectPatient', (int) $patientB->id)
            ->assertSet('selectedPatientId', (int) $patientA->id);
    });

    it('prevents Guardian A from reading Guardian B pending countdown', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        $result = Livewire::test(Reports::class)
            ->instance()
            ->pendingCountdown($patientB->fresh());

        expect($result)->toBeNull();
    });

    it('prevents Guardian A from approving Guardian B patient reports access', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        expect(fn () => app(IPatientPortalService::class)->approveReportsAccess((int) $patientB->id, (int) $guardianA->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        $patientB->refresh();
        expect($patientB->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('prevents Guardian A from declining Guardian B patient reports access', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        expect(fn () => app(IPatientPortalService::class)->declineReportsAccess((int) $patientB->id, (int) $guardianA->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        $patientB->refresh();
        expect($patientB->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('does not expose Guardian B child name in Guardian A dashboard HTML', function (): void {
        extract(crossGuardianScenario());

        $this->actingAs($guardianA);

        Livewire::test(Dashboard::class)
            ->assertDontSee('ChildB');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// §4 — Reports-access state machine adversarial checks
// ─────────────────────────────────────────────────────────────────────────────

describe('§4 reports-access adversarial transitions', function (): void {
    it('no-ops approveAccess on not_applicable status via direct Livewire call', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = securityTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)->call('approveAccess', (int) $patient->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::NotApplicable);
    });

    it('no-ops approveAccess on already-approved status via direct Livewire call', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = securityTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)->call('approveAccess', (int) $patient->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });

    it('no-ops declineAccess on already-declined status via direct Livewire call', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = securityTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Reports::class)->call('declineAccess', (int) $patient->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });

    it('has no client-facing Livewire method that mutates pending_since', function (): void {
        $patientUser = User::factory()->patient()->create(['is_active' => true]);
        ['profile' => $profile] = securityTherapist();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
            'pending_since' => now()->subHours(20),
        ]);

        $originalPendingSince = $patient->pending_since?->toIso8601String();

        $this->actingAs($patientUser);

        Livewire::test(Dashboard::class)
            ->call('selectPatient', (int) $patient->id);

        Livewire::test(Reports::class)
            ->call('approveAccess', (int) $patient->id);

        $patient->refresh();

        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved)
            ->and($patient->pending_since?->toIso8601String())->toBe($originalPendingSince);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// §5 — Password & activation security
// ─────────────────────────────────────────────────────────────────────────────

describe('§5 activation tokens are never persisted to logs', function (): void {
    it('does not write the raw activation token to system_errors during SMS dispatch', function (): void {
        $context = createGuardianLinkedChildViaService([
            'guardianPhone' => '+96176665555',
        ]);

        expect($context['activationUrl'])->not->toBeNull();

        $rawToken = (string) str($context['activationUrl'])->afterLast('/activate/');

        $leaked = SystemError::query()
            ->where('message_stack_trace', 'like', '%'.$rawToken.'%')
            ->exists();

        expect($leaked)->toBeFalse();
    });

    it('does not write the raw activation token to audit_logs during SMS dispatch', function (): void {
        $context = createGuardianLinkedChildViaService([
            'guardianPhone' => '+96175554444',
        ]);

        $rawToken = (string) str($context['activationUrl'])->afterLast('/activate/');

        $leaked = AuditLog::query()
            ->where(function ($q) use ($rawToken): void {
                $q->where('old_values', 'like', '%'.$rawToken.'%')
                    ->orWhere('new_values', 'like', '%'.$rawToken.'%');
            })
            ->exists();

        expect($leaked)->toBeFalse();
    });
});

describe('§5 is_temporary_password cannot be toggled from client-facing pages except password change', function (): void {
    it('does not expose a Livewire setter on Dashboard for is_temporary_password', function (): void {
        $user = User::factory()->patient()->create(['is_temporary_password' => true]);
        ['profile' => $profile] = securityTherapist();
        Patient::factory()->create([
            'user_id' => $user->id,
            'therapist_id' => $profile->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Dashboard::class)
            ->call('selectPatient', (int) Patient::query()->where('user_id', $user->id)->value('id'));

        expect((bool) $user->fresh()->is_temporary_password)->toBeTrue();
    });
});

describe('§5 send activation rate limit cannot be bypassed by varying patient id', function (): void {
    it('rate limits by patient user id regardless of which patients row triggers send', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => null,
            'phone' => '+96179999999',
        ]);
        ['profile' => $p1] = securityTherapist();
        ['profile' => $p2] = securityTherapist();

        $patient1 = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $p1->id,
        ]);
        $patient2 = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $p2->id,
        ]);

        $admin = User::factory()->admin()->create();
        RateLimiter::clear('portal-activation:'.$patientUser->id);

        $this->mock(\App\Domains\Automation\Interface\Services\INotificationDispatcher::class)
            ->shouldReceive('sendActivationSms')
            ->times(3);

        $action = app(\App\Domains\PatientPortal\Actions\SendPatientActivationAction::class);
        $phone = (string) $patientUser->phone;

        $action->execute(new \App\Domains\PatientPortal\DTO\SendPatientActivationData((int) $patient1->id, $phone, (int) $admin->id));
        $action->execute(new \App\Domains\PatientPortal\DTO\SendPatientActivationData((int) $patient2->id, $phone, (int) $admin->id));
        $action->execute(new \App\Domains\PatientPortal\DTO\SendPatientActivationData((int) $patient1->id, $phone, (int) $admin->id));

        expect(fn () => $action->execute(new \App\Domains\PatientPortal\DTO\SendPatientActivationData((int) $patient2->id, $phone, (int) $admin->id)))
            ->toThrow(\App\Domains\Automation\Exceptions\ActivationRateLimitException::class);
    });
});

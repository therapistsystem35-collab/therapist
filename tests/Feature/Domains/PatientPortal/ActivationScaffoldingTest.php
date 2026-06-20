<?php

declare(strict_types=1);

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\DTO\SmsMessageData;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\SmsDeliveryException;
use App\Domains\Automation\Interface\Channels\ISmsChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Automation\Support\PortalPasswordGenerator;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Twilio\Exceptions\TwilioException;

// ─────────────────────────────────────────────────────────────────────────────
// Local helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeAdminPortalUser(): User
{
    return User::factory()->admin()->create();
}

function makeTherapistForPortalTests(): array
{
    $user = User::factory()->therapist()->create([
        'phone' => fake()->unique()->e164PhoneNumber(),
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makePatientForPortal(?string $phone = null): array
{
    ['user' => $therapistUser, 'profile' => $profile] = makeTherapistForPortalTests();

    $patientPhone = $phone ?? fake()->unique()->e164PhoneNumber();
    $patientUser = User::factory()->patient()->create([
        'phone' => $patientPhone,
        'account_activated' => false,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->id,
    ]);

    return [
        'patientUser' => $patientUser,
        'patient' => $patient,
        'therapistUser' => $therapistUser,
        'profile' => $profile,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// PortalPasswordGenerator
// ─────────────────────────────────────────────────────────────────────────────

describe('PortalPasswordGenerator', function (): void {
    /** The safe alphabet defined in PortalPasswordGenerator. */
    $safeAlphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    it('returns the correct XXXX-XXXX-XXXX format with safe-alphabet characters only', function () use ($safeAlphabet): void {
        $password = PortalPasswordGenerator::generate();
        $pattern = '/^[' . preg_quote($safeAlphabet, '/') . ']{4}-[' . preg_quote($safeAlphabet, '/') . ']{4}-[' . preg_quote($safeAlphabet, '/') . ']{4}$/';
        expect($password)->toMatch($pattern);
    });

    it('never contains ambiguous characters (0, O, I, l, 1) across 1000 samples', function (): void {
        for ($i = 0; $i < 1000; $i++) {
            $p = PortalPasswordGenerator::generate();
            expect($p)->not->toContain('0')
                ->not->toContain('O')
                ->not->toContain('I')
                ->not->toContain('l')
                ->not->toContain('1');
        }
    });

    it('generates 1000 unique passwords (no duplicates from broken RNG)', function (): void {
        $results = [];
        for ($i = 0; $i < 1000; $i++) {
            $results[] = PortalPasswordGenerator::generate();
        }
        expect(count(array_unique($results)))->toBe(1000);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// SmsChannel — uses a duck-typed mock client
// ─────────────────────────────────────────────────────────────────────────────

describe('SmsChannel', function (): void {
    it('calls the Twilio client with the correct to and body', function (): void {
        $calls = [];

        // Duck-typed mock: any object with messages->create() satisfies the channel.
        $mockClient = new class ($calls) {
            public object $messages;

            public function __construct(array &$callsRef)
            {
                $this->messages = new class ($callsRef) {
                    public function __construct(private array &$ref) {}

                    public function create(string $to, array $params): object
                    {
                        $this->ref[] = ['to' => $to, 'params' => $params];

                        return new \stdClass;
                    }
                };
            }
        };

        $channel = new \App\Domains\Automation\Channels\SmsChannel($mockClient);
        $channel->send(new SmsMessageData(to: '+9611234567', body: 'Hello test'));

        expect($calls)->toHaveCount(1)
            ->and($calls[0]['to'])->toBe('+9611234567')
            ->and($calls[0]['params']['body'])->toBe('Hello test');
    });

    it('logs SystemError and throws SmsDeliveryException on TwilioException', function (): void {
        $failingClient = new class {
            public object $messages;

            public function __construct()
            {
                $this->messages = new class {
                    public function create(string $to, array $params): never
                    {
                        throw new TwilioException('Network error', 503);
                    }
                };
            }
        };

        $channel = new \App\Domains\Automation\Channels\SmsChannel($failingClient);

        expect(fn () => $channel->send(new SmsMessageData(to: '+9611234567', body: 'Hi')))
            ->toThrow(SmsDeliveryException::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%Network error%')
            ->exists()
        )->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// NotificationDispatcher — ISmsChannel interface mocks
// ─────────────────────────────────────────────────────────────────────────────

describe('NotificationDispatcher', function (): void {
    it('sends to the patient own phone when available', function (): void {
        $sentTo = null;

        $mockChannel = new class ($sentTo) implements ISmsChannel {
            public function __construct(public mixed &$captured) {}

            public function send(SmsMessageData $data): void
            {
                $this->captured = $data->to;
            }
        };

        $patientUser = User::factory()->patient()->create([
            'phone' => '+9611111111',
            'first_name' => 'Ali',
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));
        $dispatcher->sendActivationSms($patientUser, 'Test-123-Pass');

        expect($sentTo)->toBe('+9611111111');
    });

    it('uses the shared /login URL in the SMS body, not patient-login', function (): void {
        $sentBody = null;

        $mockChannel = new class ($sentBody) implements ISmsChannel {
            public function __construct(public mixed &$captured) {}

            public function send(SmsMessageData $data): void
            {
                $this->captured = $data->body;
            }
        };

        $patientUser = User::factory()->patient()->create([
            'phone' => '+9611111111',
            'first_name' => 'Ali',
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));
        $dispatcher->sendActivationSms($patientUser, 'Test-123-Pass');

        expect($sentBody)->toContain('theralink.care/login')
            ->and($sentBody)->not->toContain('patient-login');
    });

    it('falls back to the first linked guardian phone when patient has no phone', function (): void {
        $sentTo = null;

        $mockChannel = new class ($sentTo) implements ISmsChannel {
            public function __construct(public mixed &$captured) {}

            public function send(SmsMessageData $data): void
            {
                $this->captured = $data->to;
            }
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $guardianUser = User::factory()->patient()->create(['phone' => '+9619876543']);

        ['profile' => $profile] = makeTherapistForPortalTests();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));
        $dispatcher->sendActivationSms($patientUser, 'Test-123-Pass');

        expect($sentTo)->toBe('+9619876543');
    });

    it('syncs the temporary password to a guardian-only recipient when SMS goes to guardian phone', function (): void {
        $mockChannel = new class implements ISmsChannel {
            public function send(SmsMessageData $data): void {}
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $guardianUser = User::factory()->patient()->create(['phone' => '+9619876543']);

        ['profile' => $profile] = makeTherapistForPortalTests();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $plainPassword = 'Abcd-Efgh-Ijkl';

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));
        $dispatcher->sendActivationSms($patientUser, $plainPassword);

        $guardianUser->refresh();

        expect((bool) $guardianUser->is_temporary_password)->toBeTrue()
            ->and(\Illuminate\Support\Facades\Hash::check($plainPassword, (string) $guardianUser->password))->toBeTrue()
            ->and(Patient::query()->where('user_id', $guardianUser->id)->exists())->toBeFalse();
    });

    it('does not overwrite credentials for a guardian who is also a direct patient', function (): void {
        $mockChannel = new class implements ISmsChannel {
            public function send(SmsMessageData $data): void {}
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $guardianUser = User::factory()->patient()->create([
            'phone' => '+9619876543',
            'password' => bcrypt('keep-my-password'),
            'is_temporary_password' => false,
        ]);
        $originalPassword = $guardianUser->password;

        ['profile' => $ownProfile] = makeTherapistForPortalTests();
        ['profile' => $childProfile] = makeTherapistForPortalTests();

        Patient::factory()->create([
            'user_id' => $guardianUser->id,
            'therapist_id' => $ownProfile->id,
        ]);

        $childPatient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $childProfile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $childPatient->id,
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));
        $dispatcher->sendActivationSms($patientUser, 'New-Temp-Pass');

        $guardianUser->refresh();

        expect($guardianUser->password)->toBe($originalPassword)
            ->and((bool) $guardianUser->is_temporary_password)->toBeFalse();
    });

    it('logs SystemError and does not throw when no phone is available', function (): void {
        $noOpChannel = new class implements ISmsChannel {
            public function send(SmsMessageData $data): void {}
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);

        $dispatcher = new NotificationDispatcher($noOpChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));

        expect(fn () => $dispatcher->sendActivationSms($patientUser, 'Test-123-Pass'))
            ->not->toThrow(\Throwable::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%Portal activation SMS skipped%')
            ->exists()
        )->toBeTrue();
    });

    it('swallows SmsDeliveryException and logs SystemError — never throws', function (): void {
        $failChannel = new class implements ISmsChannel {
            public function send(SmsMessageData $data): void
            {
                throw new SmsDeliveryException('delivery failed');
            }
        };

        $patientUser = User::factory()->patient()->create(['phone' => '+9611111111']);

        $dispatcher = new NotificationDispatcher($failChannel, app(\App\Domains\Patients\Interface\Services\IPatientSearchService::class));

        expect(fn () => $dispatcher->sendActivationSms($patientUser, 'Test-123-Pass'))
            ->not->toThrow(\Throwable::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%delivery failed%')
            ->exists()
        )->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// PatientPortalService::enablePortalAccess
// ─────────────────────────────────────────────────────────────────────────────

describe('IPatientPortalService::enablePortalAccess', function (): void {
    it('throws 403 when the caller is not an admin', function (): void {
        ['patient' => $patient] = makePatientForPortal();
        $nonAdmin = User::factory()->therapist()->create();

        expect(fn () => app(IPatientPortalService::class)->enablePortalAccess((int) $patient->id, (int) $nonAdmin->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    });

    it('is idempotent when account is already activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $patientUser->forceFill(['account_activated' => true])->save();
        $admin = makeAdminPortalUser();

        app(IPatientPortalService::class)->enablePortalAccess((int) $patient->id, (int) $admin->id);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_access_enabled')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(0);
    });

    it('stamps portal_enabled_at and does NOT generate a password or send SMS', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        // SMS dispatcher must NOT be called — passwords are set at creation time.
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $passwordBefore = $patientUser->password;

        app(IPatientPortalService::class)->enablePortalAccess((int) $patient->id, (int) $admin->id);

        $patientUser->refresh();
        expect($patientUser->portal_enabled_at)->not->toBeNull();
        // Password must be unchanged.
        expect($patientUser->password)->toBe($passwordBefore);
        // is_temporary_password is set at creation time — service must not touch it.
        expect((bool) $patientUser->is_temporary_password)->toBeFalse();
    });

    it('writes a patient.portal_access_enabled audit event', function (): void {
        ['patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        app(IPatientPortalService::class)->enablePortalAccess((int) $patient->id, (int) $admin->id);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_access_enabled')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// PatientPortalService::resendActivation
// ─────────────────────────────────────────────────────────────────────────────

describe('IPatientPortalService::resendActivation', function (): void {
    it('throws 403 when the caller is not an admin', function (): void {
        ['patient' => $patient] = makePatientForPortal();
        $nonAdmin = User::factory()->therapist()->create();

        expect(fn () => app(IPatientPortalService::class)->resendActivation((int) $patient->id, (int) $nonAdmin->id))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    });

    it('is a no-op when account is already activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $patientUser->forceFill(['account_activated' => true])->save();
        $admin = makeAdminPortalUser();

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        app(IPatientPortalService::class)->resendActivation((int) $patient->id, (int) $admin->id);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_resent')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(0);
    });

    it('generates a new password, sets is_temporary_password, sends SMS and writes audit event', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        app(IPatientPortalService::class)->resendActivation((int) $patient->id, (int) $admin->id);

        $patientUser->refresh();
        expect((bool) $patientUser->is_temporary_password)->toBeTrue();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_resent')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('throws ActivationRateLimitException after 3 resends', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        // Clear any stale rate-limiter state for this patient.
        RateLimiter::clear('portal-activation:'.$patientUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->times(3);

        $service = app(IPatientPortalService::class);

        $service->resendActivation((int) $patient->id, (int) $admin->id);
        $service->resendActivation((int) $patient->id, (int) $admin->id);
        $service->resendActivation((int) $patient->id, (int) $admin->id);

        expect(fn () => $service->resendActivation((int) $patient->id, (int) $admin->id))
            ->toThrow(ActivationRateLimitException::class);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Admin UI — PatientDetail page
// ─────────────────────────────────────────────────────────────────────────────

describe('Admin PatientDetail — portal access UI', function (): void {
    it('enable portal access button fires action and shows success toast', function (): void {
        ['patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        $encryptedId = EncryptedId::encode((int) $patient->id);

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->call('enablePortalAccess')
            ->assertHasNoErrors()
            ->assertNotified();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_access_enabled')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('shows rate-limit error on portalRateLimitError property when resend limit exceeded', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        RateLimiter::clear('portal-activation:'.$patientUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->times(3);

        $encryptedId = EncryptedId::encode((int) $patient->id);

        $component = Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class);

        $component->call('resendActivation');
        $component->call('resendActivation');
        $component->call('resendActivation');
        $component->call('resendActivation'); // 4th — hits rate limit.

        $component->assertSet('portalRateLimitError', 'Too many activation messages sent. Try again in an hour.');
    });

    it('shows no-phone notice when patient and guardians have no phone', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeTherapistForPortalTests();
        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
        ]);
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        $encryptedId = EncryptedId::encode((int) $patient->id);

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->assertSee('No phone on file');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Therapist UI — read-only portal badge
// ─────────────────────────────────────────────────────────────────────────────

describe('Physio PatientProfile — read-only portal badge', function (): void {
    it('shows "Portal not activated" badge when portal has never been enabled', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Portal not activated');
    });

    it('shows "Activation pending" badge when portal enabled but not yet activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $patientUser->forceFill(['portal_enabled_at' => now(), 'account_activated' => false])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Activation pending');
    });

    it('shows "Portal active" badge when account is activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $patientUser->forceFill(['portal_enabled_at' => now(), 'account_activated' => true])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Portal active')
            ->assertSee('Identity and contact details can only be set at creation');
    });

    it('has no action buttons on the therapist profile page under any state', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertDontSee('Enable Portal Access')
            ->assertDontSee('Re-send Activation');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Patient first login — account_activated flip
// ─────────────────────────────────────────────────────────────────────────────

describe('Patient first login — account_activated flip', function (): void {
    it('flips account_activated to true on first successful login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_activated' => false]);

        $loginResponse = new LoginResponse;
        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        $ref = new \ReflectionMethod(LoginResponse::class, 'activatePatientOnFirstLogin');
        $ref->setAccessible(true);
        $ref->invoke($loginResponse, $patientUser, $request);

        $patientUser->refresh();
        expect((bool) $patientUser->account_activated)->toBeTrue();
        expect($patientUser->activated_at)->not->toBeNull();
    });

    it('flips not_applicable → pending for non-first therapist relationships on first login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_activated' => false]);

        ['profile' => $p1] = makeTherapistForPortalTests();
        ['profile' => $p2] = makeTherapistForPortalTests();

        $firstPatient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $p1->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ]);

        $secondPatient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $p2->id,
            'reports_access_status' => PatientReportsAccessStatus::NotApplicable->value,
        ]);

        $loginResponse = new LoginResponse;
        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        $ref = new \ReflectionMethod(LoginResponse::class, 'activatePatientOnFirstLogin');
        $ref->setAccessible(true);
        $ref->invoke($loginResponse, $patientUser, $request);

        $firstPatient->refresh();
        $secondPatient->refresh();

        expect($firstPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
        expect($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('writes patient.portal_activated audit event on first login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_activated' => false]);

        $loginResponse = new LoginResponse;
        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        $ref = new \ReflectionMethod(LoginResponse::class, 'activatePatientOnFirstLogin');
        $ref->setAccessible(true);
        $ref->invoke($loginResponse, $patientUser, $request);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activated')
            ->where('entity_id', $patientUser->id)
            ->exists()
        )->toBeTrue();
    });

    it('flashes portal_welcome when is_temporary_password is true on first login', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_activated' => false,
            'is_temporary_password' => true,
        ]);

        $loginResponse = new LoginResponse;
        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        $ref = new \ReflectionMethod(LoginResponse::class, 'activatePatientOnFirstLogin');
        $ref->setAccessible(true);
        $ref->invoke($loginResponse, $patientUser, $request);

        expect($request->session()->get('portal_welcome'))->toContain('temporary password');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Profile::savePassword — clears is_temporary_password
// ─────────────────────────────────────────────────────────────────────────────

describe('Profile page — is_temporary_password reset', function (): void {
    it('sets is_temporary_password to false on successful password change', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_temporary_password' => true,
        ]);
        $this->actingAs($patientUser);

        Livewire::test(\App\Filament\Patient\Pages\Profile::class)
            ->set('currentPassword', 'password')
            ->set('newPassword', 'NewSecurePass1!')
            ->set('newPasswordConfirmation', 'NewSecurePass1!')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertNotified();

        $patientUser->refresh();
        expect((bool) $patientUser->is_temporary_password)->toBeFalse();
    });

    it('does not clear is_temporary_password when current password is wrong', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_temporary_password' => true,
        ]);
        $this->actingAs($patientUser);

        Livewire::test(\App\Filament\Patient\Pages\Profile::class)
            ->set('currentPassword', 'wrong-password')
            ->set('newPassword', 'NewSecurePass1!')
            ->set('newPasswordConfirmation', 'NewSecurePass1!')
            ->call('savePassword');

        $patientUser->refresh();
        expect((bool) $patientUser->is_temporary_password)->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Patient portal — temporary-password banner
// ─────────────────────────────────────────────────────────────────────────────

describe('Patient portal — temporary password banner', function (): void {
    it('shows the temporary password banner when is_temporary_password is true', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_temporary_password' => true,
        ]);

        $this->actingAs($patientUser)
            ->get('/patient-dashboard')
            ->assertOk()
            ->assertSee('temporary password', false);
    });

    it('does not show the banner when is_temporary_password is false', function (): void {
        $patientUser = User::factory()->patient()->create([
            'is_temporary_password' => false,
        ]);

        $this->actingAs($patientUser)
            ->get('/patient-dashboard')
            ->assertOk()
            ->assertDontSee('You are using a temporary password', false);
    });
});

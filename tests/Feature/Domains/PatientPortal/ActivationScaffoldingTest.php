<?php

declare(strict_types=1);

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Automation\Support\PortalPasswordGenerator;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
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

function makeGuardianPatientForPortal(?string $patientPhone = null, ?string $guardianPhone = null): array
{
    $context = makePatientForPortal($patientPhone);
    $guardianUser = User::factory()->patient()->create([
        'phone' => $guardianPhone ?? fake()->unique()->e164PhoneNumber(),
    ]);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianUser->id,
        'patient_id' => $context['patient']->id,
    ]);

    return array_merge($context, ['guardianUser' => $guardianUser]);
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
// WhatsAppChannel — uses a duck-typed mock client
// ─────────────────────────────────────────────────────────────────────────────

describe('WhatsAppChannel', function (): void {
    it('calls the Twilio client with whatsapp-prefixed to and template params', function (): void {
        $calls = [];
        config([
            'services.twilio.whatsapp_from' => '+14155238886',
            'services.twilio.whatsapp_activation_template' => 'HXtesttemplate',
        ]);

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

        $channel = new \App\Domains\Automation\Channels\WhatsAppChannel($mockClient);
        $channel->send(new MessageData(
            to: '+9611234567',
            body: 'Hello test',
            variables: ['1' => 'https://theralink.test/activate/token'],
        ));

        expect($calls)->toHaveCount(1)
            ->and($calls[0]['to'])->toBe('whatsapp:+9611234567')
            ->and($calls[0]['params']['from'])->toBe('whatsapp:+14155238886')
            ->and($calls[0]['params']['contentSid'])->toBe('HXtesttemplate')
            ->and($calls[0]['params']['contentVariables'])->toBe('{"1":"https:\\/\\/theralink.test\\/activate\\/token"}');
    });

    it('logs SystemError and throws MessageDeliveryException on TwilioException', function (): void {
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

        $channel = new \App\Domains\Automation\Channels\WhatsAppChannel($failingClient);

        expect(fn () => $channel->send(new MessageData(to: '+9611234567', body: 'Hi')))
            ->toThrow(MessageDeliveryException::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%Network error%')
            ->exists()
        )->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// NotificationDispatcher — IMessageChannel interface mocks
// ─────────────────────────────────────────────────────────────────────────────

describe('NotificationDispatcher', function (): void {
    it('sends to the patient own phone when available', function (): void {
        $sentTo = null;

        $mockChannel = new class ($sentTo) implements IMessageChannel {
            public function __construct(public mixed &$captured) {}

            public function send(MessageData $data): void
            {
                $this->captured = $data->to;
            }
        };

        $patientUser = User::factory()->patient()->create([
            'phone' => '+9611111111',
            'first_name' => 'Ali',
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel);
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123');

        expect($sentTo)->toBe('+9611111111');
    });

    it('includes the activation URL in the template variables', function (): void {
        $sentBody = null;

        $mockChannel = new class ($sentBody) implements IMessageChannel {
            public function __construct(public mixed &$captured) {}

            public function send(MessageData $data): void
            {
                $this->captured = $data->body;
            }
        };

        $patientUser = User::factory()->patient()->create([
            'phone' => '+9611111111',
            'first_name' => 'Ali',
        ]);

        $activationUrl = 'https://theralink.test/activate/sampletoken123';
        $dispatcher = new NotificationDispatcher($mockChannel);
        $dispatcher->sendActivationMessage($patientUser, $activationUrl);

        expect($sentBody)->toContain($activationUrl)
            ->and($sentBody)->toContain('Activate your account')
            ->and($sentBody)->not->toContain('Password:');
    });

    it('falls back to the first linked guardian phone when patient has no phone', function (): void {
        $sentTo = null;

        $mockChannel = new class ($sentTo) implements IMessageChannel {
            public function __construct(public mixed &$captured) {}

            public function send(MessageData $data): void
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

        $dispatcher = new NotificationDispatcher($mockChannel);
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123');

        expect($sentTo)->toBe('+9619876543');
    });

    it('does not write a password to the guardian when WhatsApp goes to guardian phone', function (): void {
        $mockChannel = new class implements IMessageChannel {
            public function send(MessageData $data): void {}
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);
        $guardianUser = User::factory()->patient()->create(['phone' => '+9619876543']);
        $guardianPasswordBefore = $guardianUser->password;

        ['profile' => $profile] = makeTherapistForPortalTests();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel);
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123');

        $guardianUser->refresh();

        expect($guardianUser->password)->toBe($guardianPasswordBefore)
            ->and((bool) $guardianUser->is_temporary_password)->toBeFalse()
            ->and(Patient::query()->where('user_id', $guardianUser->id)->exists())->toBeFalse();
    });

    it('does not overwrite credentials for a guardian who is also a direct patient', function (): void {
        $mockChannel = new class implements IMessageChannel {
            public function send(MessageData $data): void {}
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

        $dispatcher = new NotificationDispatcher($mockChannel);
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123');

        $guardianUser->refresh();

        expect($guardianUser->password)->toBe($originalPassword)
            ->and((bool) $guardianUser->is_temporary_password)->toBeFalse();
    });

    it('logs SystemError and does not throw when no phone is available', function (): void {
        $noOpChannel = new class implements IMessageChannel {
            public function send(MessageData $data): void {}
        };

        $patientUser = User::factory()->patient()->create(['phone' => null]);

        $dispatcher = new NotificationDispatcher($noOpChannel);

        expect(fn () => $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123'))
            ->not->toThrow(\Throwable::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%Portal activation message skipped%')
            ->exists()
        )->toBeTrue();
    });

    it('swallows MessageDeliveryException and logs SystemError — never throws', function (): void {
        $failChannel = new class implements IMessageChannel {
            public function send(MessageData $data): void
            {
                throw new MessageDeliveryException('delivery failed');
            }
        };

        $patientUser = User::factory()->patient()->create(['phone' => '+9611111111']);

        $dispatcher = new NotificationDispatcher($failChannel);

        expect(fn () => $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123'))
            ->not->toThrow(\Throwable::class);

        expect(SystemError::query()
            ->where('message_stack_trace', 'like', '%delivery failed%')
            ->exists()
        )->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// SendPatientActivationAction — manual send / resend (B2)
// ─────────────────────────────────────────────────────────────────────────────

describe('SendPatientActivationAction — manual send', function (): void {
    it('issues activation token and sends WhatsApp message on first send', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        app(\App\Domains\PatientPortal\Actions\SendPatientActivationAction::class)->execute(
            new \App\Domains\PatientPortal\DTO\SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: (string) $patientUser->phone,
                actorUserId: (int) $admin->id,
            ),
        );

        $patientUser->refresh();
        expect((bool) $patientUser->is_temporary_password)->toBeFalse();
        expect(\App\Domains\PatientPortal\Models\AccountActivationToken::query()->where('user_id', $patientUser->id)->exists())->toBeTrue();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_sent')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('throws ActivationRateLimitException after 1 send per hour', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        RateLimiter::clear('portal-activation:'.$patientUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        $action = app(\App\Domains\PatientPortal\Actions\SendPatientActivationAction::class);
        $data = new \App\Domains\PatientPortal\DTO\SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $admin->id,
        );

        $action->execute($data);

        expect(fn () => $action->execute($data))
            ->toThrow(ActivationRateLimitException::class);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Admin UI — PatientDetail page
// ─────────────────────────────────────────────────────────────────────────────

describe('Admin PatientDetail — portal activation section (B2)', function (): void {
    it('send activation link fires action and shows success toast', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makeGuardianPatientForPortal();
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        $encryptedId = EncryptedId::encode((int) $patient->id);

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone)
            ->call('sendActivationLink')
            ->assertHasNoErrors()
            ->assertNotified();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_sent')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('shows rate-limit error on portalActivationRateLimitError when send limit exceeded', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makeGuardianPatientForPortal();
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        RateLimiter::clear('portal-activation:'.$patientUser->id);

        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once();

        $encryptedId = EncryptedId::encode((int) $patient->id);

        $component = Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->set('activationSendPhone', (string) $patientUser->phone);

        $component->call('sendActivationLink');
        $component->call('sendActivationLink');

        $component->assertSet('portalActivationRateLimitError', \App\Domains\PatientPortal\Actions\SendPatientActivationAction::RATE_LIMIT_MESSAGE);
    });

    it('shows activation section for patients without legacy resend controls', function (): void {
        ['patient' => $patient] = makeGuardianPatientForPortal();
        $admin = makeAdminPortalUser();
        $this->actingAs($admin);

        $encryptedId = EncryptedId::encode((int) $patient->id);

        Livewire::withQueryParams(['patient' => $encryptedId])
            ->test(PatientDetail::class)
            ->assertSee('Activate guardian portal access')
            ->assertDontSee('Enable Portal Access')
            ->assertDontSee('Re-send Activation');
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
        $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Activation pending');
    });

    it('shows "Portal active" badge when account is activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $patientUser->forceFill(['portal_enabled_at' => now(), 'account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertSee('Portal active')
            ->assertDontSee('Identity and contact details can only be set at creation');
    });

    it('does not show inline activation controls on therapist profile when portal is not yet active', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = makeGuardianPatientForPortal();
        $this->actingAs($therapistUser);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->assertDontSee('Send activation link')
            ->assertSee('Resend activation link')
            ->assertDontSee('Enable Portal Access')
            ->assertDontSee('Re-send Activation');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Patient first login — account_claimed_at stamp
// ─────────────────────────────────────────────────────────────────────────────

function invokeClaimPortalAccountOnFirstLogin(User $user, \Illuminate\Http\Request $request): void
{
    $loginResponse = new LoginResponse;
    $ref = new \ReflectionMethod(LoginResponse::class, 'claimPortalAccountOnFirstLogin');
    $ref->setAccessible(true);
    $ref->invoke($loginResponse, $user, $request);
}

describe('Patient first login — account_claimed_at stamp', function (): void {
    it('stamps account_claimed_at on first successful login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser, $request);

        $patientUser->refresh();
        expect($patientUser->account_claimed_at)->not->toBeNull();
    });

    it('flips not_applicable → pending for non-first therapist relationships on first login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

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

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser, $request);

        $firstPatient->refresh();
        $secondPatient->refresh();

        expect($firstPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
        expect($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('writes patient.portal_activated audit event on first login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser, $request);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activated')
            ->where('entity_id', $patientUser->id)
            ->exists()
        )->toBeTrue();
    });

    it('flashes portal_welcome when is_temporary_password is true on first login', function (): void {
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => null,
            'is_temporary_password' => true,
        ]);

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser, $request);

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

<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Responses\LoginResponse;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Automation\Support\PortalPasswordGenerator;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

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
        'therapist_id' => $profile->user_id,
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
        $pattern = '/^['.preg_quote($safeAlphabet, '/').']{4}-['.preg_quote($safeAlphabet, '/').']{4}-['.preg_quote($safeAlphabet, '/').']{4}$/';
        expect($password)->toMatch($pattern);
    });

    it('generates unique passwords across a modest sample', function (): void {
        $results = [];
        for ($i = 0; $i < 50; $i++) {
            $results[] = PortalPasswordGenerator::generate();
        }
        expect(count(array_unique($results)))->toBe(50);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// TwilioWhatsAppChannel — uses a duck-typed mock client
// ─────────────────────────────────────────────────────────────────────────────

describe('TwilioWhatsAppChannel', function (): void {
    it('calls the Twilio client with whatsapp-prefixed to and template params', function (): void {
        $calls = [];
        config([
            'services.twilio.whatsapp_from' => '+15555550100',
            'services.twilio.whatsapp_activation_template' => 'HXtesttemplate',
        ]);

        $mockClient = new class($calls)
        {
            public object $messages;

            public function __construct(array &$callsRef)
            {
                $this->messages = new class($callsRef)
                {
                    public function __construct(private array &$ref) {}

                    public function create(string $to, array $params): object
                    {
                        $this->ref[] = ['to' => $to, 'params' => $params];

                        return new \stdClass;
                    }
                };
            }
        };

        $channel = new \App\Domains\Automation\Channels\TwilioWhatsAppChannel($mockClient);
        $channel->send(new MessageData(
            to: '+9611234567',
            body: 'Hello test',
            variables: ['1' => 'token'],
        ));

        expect($calls)->toHaveCount(1)
            ->and($calls[0]['to'])->toBe('whatsapp:+9611234567')
            ->and($calls[0]['params']['from'])->toBe('whatsapp:+15555550100')
            ->and($calls[0]['params']['contentSid'])->toBe('HXtesttemplate')
            ->and($calls[0]['params']['contentVariables'])->toBe('{"1":"token"}');
    });

    it('rejects the Twilio sandbox sender before calling the API', function (): void {
        config([
            'services.twilio.whatsapp_from' => 'whatsapp:+14155238886',
            'services.twilio.whatsapp_activation_template' => 'HXtesttemplate',
        ]);

        $calls = [];
        $mockClient = new class($calls)
        {
            public object $messages;

            public function __construct(array &$callsRef)
            {
                $this->messages = new class($callsRef)
                {
                    public function __construct(private array &$ref) {}

                    public function create(string $to, array $params): object
                    {
                        $this->ref[] = ['to' => $to, 'params' => $params];

                        return new \stdClass;
                    }
                };
            }
        };

        $channel = new \App\Domains\Automation\Channels\TwilioWhatsAppChannel($mockClient);

        expect(fn () => $channel->send(new MessageData(
            to: '+9611234567',
            body: '',
            variables: ['1' => 'token'],
            contentSid: 'HXtesttemplate',
        )))->toThrow(MessageDeliveryException::class, 'sandbox sender cannot send Content Templates');

        expect($calls)->toBeEmpty();
    });

});

// ─────────────────────────────────────────────────────────────────────────────
// NotificationDispatcher — IMessageChannel interface mocks
// ─────────────────────────────────────────────────────────────────────────────

describe('NotificationDispatcher', function (): void {
    it('sends to the patient own phone when available', function (): void {
        $sentTo = null;

        $mockChannel = new class($sentTo) implements IMessageChannel
        {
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

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Settings\Services\AdminSettingService::class));
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123', 'sampletoken123');

        expect($sentTo)->toBe('+9611111111');
    });

    it('falls back to the first linked guardian phone when patient has no phone', function (): void {
        $sentTo = null;

        $mockChannel = new class($sentTo) implements IMessageChannel
        {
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
            'therapist_id' => $profile->user_id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $dispatcher = new NotificationDispatcher($mockChannel, app(\App\Domains\Settings\Services\AdminSettingService::class));
        $dispatcher->sendActivationMessage($patientUser, 'https://theralink.test/activate/sampletoken123', 'sampletoken123');

        expect($sentTo)->toBe('+9619876543');
    });

});

// ─────────────────────────────────────────────────────────────────────────────
// AccountActivationService — manual send / resend (B2)
// ─────────────────────────────────────────────────────────────────────────────

describe('AccountActivationService — manual send', function (): void {
    it('issues activation token and sends WhatsApp message on first send', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePatientForPortal();
        $admin = makeAdminPortalUser();

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

        app(\App\Domains\PatientPortal\Services\AccountActivationService::class)->sendPatientActivationData(
            new \App\Domains\PatientPortal\DTO\SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: (string) $patientUser->phone,
                actorUserId: (int) $admin->id,
            ),
        );

        $patientUser->refresh();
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

        Cache::flush();

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->once()->andReturnTrue();

        $action = app(\App\Domains\PatientPortal\Services\AccountActivationService::class);
        $data = new \App\Domains\PatientPortal\DTO\SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: (string) $patientUser->phone,
            actorUserId: (int) $admin->id,
        );

        $action->sendPatientActivationData($data);

        expect(fn () => $action->sendPatientActivationData($data))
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

        $this->mock(NotificationDispatcher::class)->shouldReceive('sendActivationMessage')->andReturnTrue();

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

});

// ─────────────────────────────────────────────────────────────────────────────
// Therapist UI — read-only portal badge
// ─────────────────────────────────────────────────────────────────────────────

describe('Physio PatientProfile — read-only portal badge', function (): void {
    it('shows "Portal not activated" badge when portal has never been enabled', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $this->actingAs($therapistUser);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->assertSee('Portal not activated');
    });

    it('shows "Portal active" badge when account is activated', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = makePatientForPortal();
        $patientUser->forceFill(['portal_enabled_at' => now(), 'account_claimed_at' => now()])->save();
        $this->actingAs($therapistUser);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->assertSee('Portal active')
            ->assertDontSee('Identity and contact details can only be set at creation');
    });

});

// ─────────────────────────────────────────────────────────────────────────────
// Patient first login — account_claimed_at stamp
// ─────────────────────────────────────────────────────────────────────────────

function invokeClaimPortalAccountOnFirstLogin(User $user): void
{
    $loginResponse = new LoginResponse;
    $ref = new \ReflectionMethod(LoginResponse::class, 'claimPortalAccountOnFirstLogin');
    $ref->setAccessible(true);
    $ref->invoke($loginResponse, $user);
}

describe('Patient first login — account_claimed_at stamp', function (): void {
    it('stamps account_claimed_at on first successful login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser);

        $patientUser->refresh();
        expect($patientUser->account_claimed_at)->not->toBeNull();
    });

    it('writes patient.portal_activated audit event on first login', function (): void {
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

        $request = \Illuminate\Http\Request::create('/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->actingAs($patientUser);

        invokeClaimPortalAccountOnFirstLogin($patientUser);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activated')
            ->where('entity_id', $patientUser->id)
            ->exists()
        )->toBeTrue();
    });
});

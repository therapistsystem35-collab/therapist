<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function activationLinkTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function captureActivationMessage(): \stdClass
{
    $state = new \stdClass;
    $state->url = null;

    $mockChannel = new class($state) implements IMessageChannel
    {
        public function __construct(private \stdClass $state) {}

        public function send(MessageData $data): void
        {
            if (preg_match('#(https?://[^\s]+/activate/[A-Za-z0-9]+)#', $data->body, $matches) === 1) {
                $this->state->url = $matches[1];
            }
        }
    };

    test()->instance(IMessageChannel::class, $mockChannel);

    return $state;
}

function extractActivationToken(string $url): string
{
    expect($url)->toMatch('#/activate/[A-Za-z0-9]+$#');

    return (string) str($url)->afterLast('/activate/');
}

function submitActivationPassword(string $token, string $password = 'SecurePass1!'): \Illuminate\Testing\TestResponse
{
    return test()->post('/activate/'.$token, withTurnstile([
        'password' => $password,
        'password_confirmation' => $password,
    ]));
}

function activationSpaState(\Illuminate\Testing\TestResponse $response): ?string
{
    $response->assertOk()->assertSee('data-portal="auth"', false);

    return data_get(spaDocumentBootstrap($response)['spa'], 'auth.activate');
}

function sendActivationForPatient(Patient $patient, string $phone, int $actorUserId): void
{
    app(AccountActivationService::class)->sendPatientActivation((int) $patient->id, $phone, $actorUserId,
    );
}

function createPhoneLessChildWithGuardian(array $overrides = []): array
{
    ['user' => $therapistUser, 'profile' => $profile] = activationLinkTherapist();
    $messageCapture = captureActivationMessage();
    $guardianPhone = (string) ($overrides['guardianPhone'] ?? '+96179998888');

    $data = therapistCreatePatientData(
        (int) $therapistUser->id,
        guardianPatientData((int) $therapistUser->id, array_merge([
            'guardianPhone' => $guardianPhone,
        ], $overrides)),
    );

    $patient = app(PatientService::class)->createForTherapist($data, (int) $profile->user_id);

    $guardianLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
    $guardianUser = User::query()->findOrFail($guardianLink->guardian_user_id);

    sendActivationForPatient($patient, $guardianPhone, (int) $therapistUser->id);

    return [
        'patient' => $patient,
        'guardianUser' => $guardianUser,
        'capturedUrl' => $messageCapture->url,
        'therapistUser' => $therapistUser,
        'profile' => $profile,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// Patient creation — link WhatsApp, no password
// ─────────────────────────────────────────────────────────────────────────────

describe('Manual activation send — activation link WhatsApp (B2)', function (): void {
    it('sends an activation link via WhatsApp instead of a password when explicitly sent', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = activationLinkTherapist();
        $messageCapture = captureActivationMessage();

        $dto = new CreatePatientData(
            therapistUserId: (int) $therapistUser->id,
            firstName: 'Link',
            middleName: null,
            lastName: 'Patient',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: '+96171000001',
            email: null,
        );

        $patient = app(PatientService::class)->createForTherapist($dto, (int) $profile->user_id);
        $user = $patient->user->fresh();

        sendActivationForPatient($patient, (string) $user->phone, (int) $therapistUser->id);

        expect($messageCapture->url)->not->toBeNull()
            ->and($messageCapture->url)->toContain('/activate/');

        expect(AuditLog::query()
            ->where('action', 'patient.portal_activation_sent')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('does not generate a usable password on the patient user row at creation', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = activationLinkTherapist();

        $dto = new CreatePatientData(
            therapistUserId: (int) $therapistUser->id,
            firstName: 'No',
            middleName: null,
            lastName: 'Login',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: '+96171000002',
            email: null,
        );

        $patient = app(PatientService::class)->createForTherapist($dto, (int) $profile->user_id);
        $user = $patient->user->fresh();

        expect(Hash::check('any-guess', (string) $user->password))->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Activation page + submit
// ─────────────────────────────────────────────────────────────────────────────

describe('Activation link — set password flow', function (): void {
    it('shows the set-password form for a valid unexpired token', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112233']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        expect(activationSpaState($this->get('/activate/'.$token)))->toBe('valid');
    });

    it('sets password, marks token consumed, and redirects to login with success flash', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112234']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        submitActivationPassword($token)
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Your account is set up — log in to continue');

        $user->refresh();
        expect(Hash::check('SecurePass1!', (string) $user->password))->toBeTrue();

        $record = AccountActivationToken::query()->where('user_id', $user->id)->sole();
        expect($record->consumed_at)->not->toBeNull();
    });

    it('shows already activated when revisiting a consumed token', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112235']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        submitActivationPassword($token);

        expect(activationSpaState($this->get('/activate/'.$token)))->toBe('consumed');
    });

    it('shows expired state for an expired token and blocks password set', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112236']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        Carbon::setTestNow(now()->addHours(49));

        expect(activationSpaState($this->get('/activate/'.$token)))->toBe('expired');
        expect(activationSpaState(submitActivationPassword($token)))->toBe('expired');

        $this->postJson('/activate/'.$token, withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]))->assertOk()->assertExactJson(['activate' => 'expired']);

        expect(Hash::check('SecurePass1!', (string) $user->fresh()->password))->toBeFalse();

        Carbon::setTestNow();
    });

    it('rejects submit when token expires between page load and submit', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112237']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        $this->get('/activate/'.$token)->assertOk();

        Carbon::setTestNow(now()->addHours(49));

        expect(activationSpaState(submitActivationPassword($token)))->toBe('expired');

        Carbon::setTestNow();
    });

    it('rejects submit when token is consumed between page load and submit', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112238']);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        $this->get('/activate/'.$token)->assertOk();

        submitActivationPassword($token, 'FirstPass1!');

        expect(activationSpaState(submitActivationPassword($token, 'SecondPass1!')))->toBe('consumed');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Login gate + account_claimed_at
// ─────────────────────────────────────────────────────────────────────────────

describe('Activation link — login integration', function (): void {
    it('blocks normal login before activation', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = activationLinkTherapist();

        $dto = new CreatePatientData(
            therapistUserId: (int) $therapistUser->id,
            firstName: 'Pre',
            middleName: null,
            lastName: 'Activate',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: '+96171000003',
            email: null,
        );

        $patient = app(PatientService::class)->createForTherapist($dto, (int) $profile->user_id);
        $user = $patient->user;

        $this->post('/login', withTurnstile([
            'email' => $user->phone,
            'password' => 'SecurePass1!',
        ]));

        $this->assertGuest();
    });

    it('stamps account_claimed_at on first login after activation', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $user = User::factory()->patient()->create([
            'phone' => '+96171112239',
            'account_claimed_at' => null,
        ]);
        $url = app(AccountActivationService::class)->issueActivationUrl($user);
        $token = extractActivationToken($url);

        submitActivationPassword($token);

        $this->post('/login', withTurnstile([
            'email' => '+96171112239',
            'password' => 'SecurePass1!',
        ]))->assertRedirect('/patient-dashboard');

        expect($user->fresh()->account_claimed_at?->toDateTimeString())->toBe('2026-06-20 10:00:00');

        Carbon::setTestNow();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Phone-less child + guardian-only
// ─────────────────────────────────────────────────────────────────────────────

describe('Activation link — phone-less child with guardian-only', function (): void {
    it('issues one token tied to the guardian and writes no password to other users', function (): void {
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'capturedUrl' => $capturedUrl] = createPhoneLessChildWithGuardian();

        expect($capturedUrl)->not->toBeNull();

        $childUser = $patient->user->fresh();
        $guardianBefore = $guardianUser->fresh()->password;

        expect(AccountActivationToken::query()->count())->toBe(1);

        $token = AccountActivationToken::query()->sole();
        expect((int) $token->user_id)->toBe((int) $guardianUser->id)
            ->and((int) $token->user_id)->not->toBe((int) $childUser->id);

        expect($guardianUser->fresh()->password)->toBe($guardianBefore)
            ->and(Hash::check('SecurePass1!', (string) $childUser->password))->toBeFalse();
    });

    it('allows guardian-only activation and login without touching the child password', function (): void {
        ['guardianUser' => $guardianUser, 'capturedUrl' => $capturedUrl] = createPhoneLessChildWithGuardian([
            'guardianPhone' => '+96178887777',
        ]);

        $token = extractActivationToken($capturedUrl);
        submitActivationPassword($token, 'GuardianPass1!');

        $this->post('/login', withTurnstile([
            'email' => '+96178887777',
            'password' => 'GuardianPass1!',
        ]))->assertRedirect('/patient-dashboard');

        $this->assertAuthenticatedAs($guardianUser->fresh());
    });

    it('does not overwrite guardian credentials when guardian is also a direct patient', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = activationLinkTherapist();
        $messageCapture = captureActivationMessage();

        $guardianUser = User::factory()->patient()->create([
            'phone' => '+96178777777',
            'password' => bcrypt('keep-my-password'),
        ]);
        $originalPassword = $guardianUser->password;

        Patient::factory()->create([
            'user_id' => $guardianUser->id,
            'therapist_id' => $profile->user_id,
        ]);

        $data = therapistCreatePatientData((int) $therapistUser->id, guardianPatientData((int) $therapistUser->id, [
            'guardianPhone' => '+96178777777',
            'guardianConfirmed' => true,
        ]));

        $patient = app(PatientService::class)->createForTherapist($data, (int) $profile->user_id);
        $childUser = $patient->user->fresh();

        sendActivationForPatient($patient, '+96178777777', (int) $therapistUser->id);

        expect($messageCapture->url)->not->toBeNull();

        $token = AccountActivationToken::query()->sole();
        expect((int) $token->user_id)->toBe((int) $childUser->id)
            ->and($guardianUser->fresh()->password)->toBe($originalPassword);
    });
});

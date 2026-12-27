<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Auth\Models\Session as AuthSession;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\TransferGuardianPortalAccessAction;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Predis\Client;

function guardianConfirmTransfer(User $guardian, Patient $patient, string $phone = '+96171234567'): void
{
    $link = GuardianPatient::query()
        ->where('guardian_user_id', $guardian->id)
        ->where('patient_id', $patient->id)
        ->whereNull('revoked_at')
        ->sole();

    test()->actingAs($guardian);
    app(TransferGuardianPortalAccessAction::class)->execute(new TransferGuardianPortalAccessData(
        guardianPatientId: (int) $link->id,
        actorUserId: (int) $guardian->id,
        patientPhone: $phone,
    ));
}

function guardianTransferCaptureMessage(): stdClass
{
    $state = new stdClass;
    $state->url = null;
    $state->count = 0;

    test()->instance(IMessageChannel::class, new class($state) implements IMessageChannel
    {
        public function __construct(private stdClass $state) {}

        public function send(MessageData $data): void
        {
            $this->state->count++;
            if (preg_match('#(https?://[^\s]+/activate/[A-Za-z0-9]+)#', $data->body, $matches) === 1) {
                $this->state->url = $matches[1];
            }
        }
    });

    return $state;
}

function guardianTransferManagedChild(): array
{
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patient = app(PatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $therapistUser->id, guardianPatientData((int) $therapistUser->id, [
            'phone' => null,
            'guardianFirstName' => 'Rana',
            'guardianLastName' => 'Haddad',
            'guardianPhone' => '+96178111111',
        ])),
        (int) $therapistUser->id,
    );

    $guardianLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
    $guardianUser = User::query()->findOrFail($guardianLink->guardian_user_id);

    return [
        'patient' => $patient->fresh(['user']),
        'guardianUser' => $guardianUser,
        'guardianLink' => $guardianLink,
    ];
}

describe('Guardian portal access transfer — session revocation', function (): void {
    it('revokes guardian sessions immediately when transfer is confirmed', function (): void {
        config(['session.driver' => 'database']);

        guardianTransferCaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser] = guardianTransferManagedChild();

        $sessionId = Str::random(40);
        $sessionCookieName = config('session.cookie');

        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $guardianUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser/1.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);

        guardianConfirmTransfer($guardianUser, $patient);

        expect(AuthSession::query()->where('user_id', $guardianUser->id)->count())->toBe(0);

        $guardianLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revoked_by_user_id)->toBe($guardianUser->id)
            ->and($guardianLink->revocation_reason)->toBe('phone_transfer');

        auth()->logout();

        test()->withUnencryptedCookie($sessionCookieName, $sessionId)
            ->get('/patient-dashboard')
            ->assertRedirect('/login');
    });

    it('keeps first-login claim idempotent after phone transfer already revoked guardian access', function (): void {
        config(['session.driver' => 'database']);

        $messageCapture = guardianTransferCaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'guardianLink' => $guardianLink] = guardianTransferManagedChild();

        guardianConfirmTransfer($guardianUser, $patient);

        auth()->logout();

        $token = (string) str($messageCapture->url)->afterLast('/activate/');

        test()->post('/activate/'.$token, withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]));

        test()->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'SecurePass1!',
        ]))->assertRedirect('/patient-dashboard');

        $guardianLink->refresh();

        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revocation_reason)->toBe('phone_transfer');
    });

    it('revokes an active guardian session when the child claims their own account', function (): void {
        config(['session.driver' => 'database']);

        $messageCapture = guardianTransferCaptureMessage();

        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $patientUser = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'account_claimed_at' => null,
            'portal_enabled_at' => now(),
        ]);

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        $guardianUser = User::factory()->patient()->create([
            'phone' => '+96178111111',
            'password' => Hash::make('guardian-password'),
            'is_active' => true,
        ]);

        $guardianLink = GuardianPatient::query()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
            'relationship' => 'mother',
        ]);

        app(AccountActivationService::class)
            ->sendPatientActivationData(new SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: '+96171234567',
                actorUserId: (int) $therapistUser->id,
            ));

        $guardianSessionId = Str::random(40);
        $sessionCookieName = config('session.cookie');

        DB::table('sessions')->insert([
            'id' => $guardianSessionId,
            'user_id' => $guardianUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser/1.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);

        $token = (string) str($messageCapture->url)->afterLast('/activate/');

        test()->post('/activate/'.$token, withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]))->assertRedirect('/login');

        test()->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'SecurePass1!',
        ]))->assertRedirect('/patient-dashboard');

        expect(AuthSession::query()->where('user_id', $guardianUser->id)->count())->toBe(0);

        $guardianLink->refresh();

        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revoked_by_user_id)->toBe($patientUser->id)
            ->and($guardianLink->revocation_reason)->toBe('account_claimed');

        auth()->logout();

        test()->withUnencryptedCookie($sessionCookieName, $guardianSessionId)
            ->get('/patient-dashboard')
            ->assertRedirect('/login');

        test()->actingAs($guardianUser);

        $visibleIds = app(PatientPortalService::class)
            ->listVisiblePatientsForViewer((int) $guardianUser->id)
            ->pluck('id')
            ->all();

        expect($visibleIds)->not->toContain($patient->id);
    });

    it('records a single transfer audit event with masked phone values', function (): void {
        guardianTransferCaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser] = guardianTransferManagedChild();

        guardianConfirmTransfer($guardianUser, $patient);

        $audit = AuditLog::query()
            ->where('action', 'patient.guardian_portal_access_transferred')
            ->where('entity_id', $patient->id)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->new_values['patient_phone'] ?? null)->toBe('***67')
            ->and($audit->new_values['guardian_phone'] ?? null)->toBe('***11')
            ->and($audit->new_values)->toHaveKey('revoked_session_count');
    });
});

describe('Guardian portal access transfer — redis session store', function (): void {
    it('destroys live redis-backed sessions indexed for revocation', function (): void {
        if (! extension_loaded('redis') && ! class_exists(Client::class)) {
            test()->markTestSkipped('Redis client not available in this environment.');
        }

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            test()->markTestSkipped('Redis is not available: '.$e->getMessage());
        }

        config([
            'session.driver' => 'redis',
            'session.store' => 'redis',
            'cache.default' => 'redis',
        ]);

        Cache::store('redis')->flush();

        $guardianUser = User::factory()->patient()->create([
            'phone' => '+96178112233',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $loginResponse = test()->post('/login', withTurnstile([
            'email' => '+96178112233',
            'password' => 'password',
        ]));

        $loginResponse->assertRedirect('/patient-dashboard');

        $sessionCookieName = config('session.cookie');
        $sessionId = $loginResponse->getCookie($sessionCookieName)?->getValue();

        expect($sessionId)->not->toBeNull()
            ->and(DB::table('sessions')->where('user_id', $guardianUser->id)->exists())->toBeTrue();

        app(RevokeUserSessionsAction::class)->execute($guardianUser->fresh(), rotateRememberToken: true);

        expect(DB::table('sessions')->where('user_id', $guardianUser->id)->count())->toBe(0);

        auth()->logout();

        test()->withUnencryptedCookie($sessionCookieName, (string) $sessionId)
            ->get('/patient-dashboard')
            ->assertRedirect('/login');
    });
});

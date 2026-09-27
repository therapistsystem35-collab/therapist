<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\DTO\ActivationLinkData;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Exceptions\ActivationTokenConsumedException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenExpiredException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenInvalidException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

final class AccountActivationService
{
    public const string SENDER_RATE_LIMIT_MESSAGE = 'You have sent the maximum number of activation links for this hour. Please wait before sending more.';

    public const string PATIENT_RATE_LIMIT_MESSAGE = 'This patient has received the maximum number of activation links for now. Please wait before sending another.';

    /** @deprecated Use PATIENT_RATE_LIMIT_MESSAGE or SENDER_RATE_LIMIT_MESSAGE. */
    public const string RATE_LIMIT_MESSAGE = self::PATIENT_RATE_LIMIT_MESSAGE;

    private const int SENDER_WINDOW_SECONDS = 3600;

    private const int LEGACY_TARGET_WINDOW_SECONDS = 3600;

    /** Fixed window for per-target activation sends (1 send per hour). */
    private const int TARGET_WINDOW_SECONDS = 3600;

    private const int TARGET_MAX_SENDS_PER_WINDOW = 1;

    private const int TOKEN_BYTES = 32;

    private const int EXPIRY_HOURS = 48;

    public function __construct(
        private readonly AdminSettingService $adminSettingService,
        private readonly PatientPortalRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function resolveActivationTargetUser(User $patientUser): User
    {
        $ownPhone = trim((string) ($patientUser->phone ?? ''));

        if ($ownPhone !== '') {
            return $patientUser;
        }

        $guardianUserId = GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('patients.user_id', $patientUser->id)
            ->orderBy('guardian_patients.created_at')
            ->value('guardian_patients.guardian_user_id');

        if ($guardianUserId === null) {
            return $patientUser;
        }

        $guardian = User::query()->find($guardianUserId);

        if ($guardian === null) {
            return $patientUser;
        }

        if (Patient::query()->where('user_id', $guardian->id)->exists()) {
            return $patientUser;
        }

        return $guardian;
    }

    public function resolveActivationPhoneUser(User $patientUser): ?User
    {
        $ownPhone = trim((string) ($patientUser->phone ?? ''));

        if ($ownPhone !== '') {
            return $patientUser;
        }

        $guardianUserId = GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('patients.user_id', $patientUser->id)
            ->orderBy('guardian_patients.created_at')
            ->value('guardian_patients.guardian_user_id');

        if ($guardianUserId === null) {
            return null;
        }

        return User::query()->find($guardianUserId);
    }

    public function lastActivationSentAt(User $patientUser): ?Carbon
    {
        $targetUser = $this->resolveActivationTargetUser($patientUser);

        $latest = AccountActivationToken::query()
            ->where('user_id', $targetUser->id)
            ->max('created_at');

        return $latest !== null ? Carbon::parse($latest) : null;
    }

    public function issueActivationUrl(User $patientUser): string
    {
        return $this->issueActivationLinkData($patientUser)->url;
    }

    public function issueActivationLinkData(User $patientUser): ActivationLinkData
    {
        $targetUser = $this->resolveActivationTargetUser($patientUser);
        $plainToken = Str::random(self::TOKEN_BYTES * 2);

        AccountActivationToken::query()->create([
            'user_id' => $targetUser->id,
            'token_hash' => $this->hashToken($plainToken),
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
        ]);

        return new ActivationLinkData(
            url: url('/activate/'.$plainToken),
            token: $plainToken,
        );
    }

    public function inspectToken(string $plainToken): ActivationTokenStatus
    {
        $record = $this->findByPlainToken($plainToken);

        if ($record === null) {
            return ActivationTokenStatus::Invalid;
        }

        if ($record->isConsumed()) {
            return ActivationTokenStatus::Consumed;
        }

        if ($record->isExpired()) {
            return ActivationTokenStatus::Expired;
        }

        return ActivationTokenStatus::Valid;
    }

    public function validateActivationPhone(string $phone): void
    {
        Validator::make(
            ['phone' => $phone],
            ['phone' => PhoneNumberRules::required()],
            ['phone.required' => 'Phone number is required.'],
        )->validate();
    }

    public function recordActivationPhone(User $patientUser, string $phone): User
    {
        $phone = trim($phone);
        $phoneUser = $this->resolveActivationPhoneUser($patientUser);

        if ($phoneUser === null) {
            $patientUser->forceFill(['phone' => $phone])->save();
            $phoneUser = $this->resolveActivationPhoneUser($patientUser->fresh());
        }

        if ($phoneUser === null) {
            throw new RuntimeException('No phone destination available. Add a patient or guardian phone number first.');
        }

        $phoneUser->forceFill(['phone' => $phone])->save();

        return $phoneUser;
    }

    public function assertActivationSendAllowed(User $targetUser, ?int $actorUserId = null): void
    {
        $settings = $this->adminSettingService->getOrCreate();

        if ($actorUserId === null || $actorUserId <= 0) {
            $targetCount = $this->incrementFixedWindowCounter(
                'portal-activation:'.$targetUser->id,
                self::LEGACY_TARGET_WINDOW_SECONDS,
            );

            if ($targetCount > 1) {
                throw ActivationRateLimitException::patient(self::PATIENT_RATE_LIMIT_MESSAGE);
            }

            return;
        }

        $senderCount = $this->incrementFixedWindowCounter(
            'portal-activation-sender:'.$actorUserId,
            self::SENDER_WINDOW_SECONDS,
        );

        if ($senderCount > max(1, (int) $settings->activation_sends_per_therapist_per_hour)) {
            throw ActivationRateLimitException::sender(self::SENDER_RATE_LIMIT_MESSAGE);
        }

        $targetCount = $this->incrementFixedWindowCounter(
            'portal-activation:'.$targetUser->id,
            self::TARGET_WINDOW_SECONDS,
        );

        if ($targetCount > self::TARGET_MAX_SENDS_PER_WINDOW) {
            throw ActivationRateLimitException::patient(self::PATIENT_RATE_LIMIT_MESSAGE);
        }
    }

    /**
     * Release the activation send slot (e.g. after a failed WhatsApp delivery)
     * so the actor can retry without waiting out the full window.
     */
    public function releaseActivationSendSlot(User $targetUser): void
    {
        Cache::forget($this->fixedWindowKey('portal-activation:'.$targetUser->id, self::LEGACY_TARGET_WINDOW_SECONDS));
        Cache::forget($this->fixedWindowKey('portal-activation:'.$targetUser->id, self::TARGET_WINDOW_SECONDS));
    }

    private function incrementFixedWindowCounter(string $baseKey, int $windowSeconds): int
    {
        $key = $this->fixedWindowKey($baseKey, $windowSeconds);
        $ttl = $this->fixedWindowTtl($windowSeconds);

        Cache::add($key, 0, $ttl);

        return (int) Cache::increment($key);
    }

    private function fixedWindowKey(string $baseKey, int $windowSeconds): string
    {
        $windowStart = intdiv(now()->timestamp, $windowSeconds) * $windowSeconds;

        return $baseKey.':'.$windowStart;
    }

    private function fixedWindowTtl(int $windowSeconds): int
    {
        $windowStart = intdiv(now()->timestamp, $windowSeconds) * $windowSeconds;
        $windowEnd = $windowStart + $windowSeconds;

        return max(1, $windowEnd - now()->timestamp + 1);
    }

    public function markPortalEnabled(User $patientUser): void
    {
        if ($patientUser->portal_enabled_at === null) {
            $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        }
    }

    public function hadPriorActivationSend(User $patientUser): bool
    {
        return AccountActivationToken::query()
            ->where('user_id', $this->resolveActivationTargetUser($patientUser)->id)
            ->exists();
    }

    public function hasCompletedActivation(User $patientUser): bool
    {
        $targetUser = $this->resolveActivationTargetUser($patientUser);

        if ($targetUser->hasClaimedAccount()) {
            return true;
        }

        return AccountActivationToken::query()
            ->where('user_id', $targetUser->id)
            ->whereNotNull('consumed_at')
            ->exists();
    }

    public function invalidatePendingActivationTokens(User $user): void
    {
        AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->delete();
    }

    public function sendPatientActivationData(SendPatientActivationData $data): void
    {
        $this->sendPatientActivation(
            $data->patientId,
            $data->phone,
            $data->actorUserId,
        );
    }

    public function sendPatientActivation(int $patientId, string $phone, int $actorUserId): void
    {
        $this->validateActivationPhone($phone);

        $patient = $this->repository->findWithUser($patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            throw new RuntimeException('Patient has no linked user account.');
        }

        if ($this->hasCompletedActivation($patientUser)) {
            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            return;
        }

        $this->recordActivationPhone($patientUser, $phone);

        $targetUser = $this->resolveActivationTargetUser($patientUser->fresh() ?? $patientUser);
        $this->assertActivationSendAllowed($targetUser, $actorUserId);
        $this->markPortalEnabled($patientUser);

        $hadPriorSend = $this->hadPriorActivationSend($patientUser);

        $responses = PatientPortalAccountCreated::dispatch($patientUser->fresh() ?? $patientUser, $actorUserId);
        $sent = ! in_array(false, $responses, true);

        if ($hadPriorSend && $sent) {
            $this->auditLogService->log(
                'patient.portal_activation_resent',
                $patient,
                $actorUserId,
                [],
                ['patient_id' => $patientId, 'actor_user_id' => $actorUserId],
            );
        }
    }

    public function activateAccountWithPassword(string $plainToken, string $password): User
    {
        return DB::transaction(function () use ($plainToken, $password): User {
            $record = AccountActivationToken::query()
                ->where('token_hash', $this->hashToken($plainToken))
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                Log::warning('Activation: invalid or expired token used', [
                    'token_hash' => $this->hashToken($plainToken),
                    'ip' => request()->ip(),
                ]);

                throw new ActivationTokenInvalidException('This activation link is not valid.');
            }

            if ($record->isConsumed()) {
                Log::warning('Activation: invalid or expired token used', [
                    'token_hash' => $this->hashToken($plainToken),
                    'ip' => request()->ip(),
                ]);

                throw new ActivationTokenConsumedException('This account has already been activated.');
            }

            if ($record->isExpired()) {
                Log::warning('Activation: invalid or expired token used', [
                    'token_hash' => $this->hashToken($plainToken),
                    'ip' => request()->ip(),
                ]);

                throw new ActivationTokenExpiredException('This activation link has expired.');
            }

            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($record->user_id);

            try {
                $user->forceFill([
                    'password' => $password,
                ])->save();

                $record->forceFill(['consumed_at' => now()])->save();
            } catch (\Throwable $e) {
                Log::error('Activation: account activation failed', [
                    'user_id' => (int) $user->id,
                    'masked_contact' => LogRedactor::maskContact((string) $user->email),
                    'exception' => $e->getMessage(),
                ]);

                throw $e;
            }

            return $user;
        });
    }

    public function findByPlainToken(string $plainToken): ?AccountActivationToken
    {
        return AccountActivationToken::query()
            ->where('token_hash', $this->hashToken($plainToken))
            ->first();
    }

    public function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function expiryHours(): int
    {
        return self::EXPIRY_HOURS;
    }
}

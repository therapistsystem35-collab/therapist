<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class AccountActivationService implements IAccountActivationService
{
    private const int TOKEN_BYTES = 32;

    private const int EXPIRY_HOURS = 48;

    public function resolveActivationTargetUser(User $patientUser): User
    {
        $ownPhone = trim((string) ($patientUser->phone ?? ''));

        if ($ownPhone !== '') {
            return $patientUser;
        }

        $guardianUserId = GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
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

    public function resolveSmsPhoneUser(User $patientUser): ?User
    {
        $ownPhone = trim((string) ($patientUser->phone ?? ''));

        if ($ownPhone !== '') {
            return $patientUser;
        }

        $guardianUserId = GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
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
        $targetUser = $this->resolveActivationTargetUser($patientUser);
        $plainToken = Str::random(self::TOKEN_BYTES * 2);

        AccountActivationToken::query()->create([
            'user_id' => $targetUser->id,
            'token_hash' => $this->hashToken($plainToken),
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
        ]);

        return url('/activate/'.$plainToken);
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

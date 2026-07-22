<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Notifications\Events\System\PatientLimitReached;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PatientLimitNotificationService
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IPatientRepository $patientRepository,
        private readonly INotificationRepository $notificationRepository,
        private readonly INotificationService $notificationService,
    ) {}

    public function notifyAfterCountIncrease(
        int $therapistUserId,
        int $previousCount,
        int $currentCount,
    ): bool {
        if ($currentCount <= $previousCount) {
            return false;
        }

        $profile = $this->therapistRepository->findByUserId($therapistUserId);
        $maxPatients = $this->finiteMaxPatients($profile);

        if ($maxPatients === null || $currentCount < $maxPatients) {
            return false;
        }

        $crossedLimit = $previousCount < $maxPatients;

        if (! $crossedLimit && $this->notificationRepository->hasPatientLimitNotification(
            $therapistUserId,
            $maxPatients,
        )) {
            return false;
        }

        return $this->dispatch($profile, $currentCount, $maxPatients);
    }

    public function reconcileAlreadyAtOrOverLimit(): int
    {
        $notified = 0;

        foreach ($this->therapistRepository->getAll() as $profile) {
            $maxPatients = $this->finiteMaxPatients($profile);

            if ($maxPatients === null) {
                continue;
            }

            $therapistUserId = (int) $profile->user_id;
            $currentCount = $this->patientRepository->countForTherapist($therapistUserId);

            if ($currentCount < $maxPatients
                || $this->notificationRepository->hasPatientLimitNotification($therapistUserId, $maxPatients)) {
                continue;
            }

            if ($this->dispatch($profile, $currentCount, $maxPatients)) {
                $notified++;
            }
        }

        return $notified;
    }

    private function finiteMaxPatients(?TherapistProfile $profile): ?int
    {
        if ($profile === null || $profile->max_patients === null) {
            return null;
        }

        $maxPatients = (int) $profile->max_patients;

        return TherapistUsageFormatter::isUnlimited($maxPatients) ? null : $maxPatients;
    }

    private function dispatch(TherapistProfile $profile, int $currentCount, int $maxPatients): bool
    {
        $therapistUserId = (int) $profile->user_id;
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return false;
        }

        $therapistName = trim(implode(' ', array_filter([
            $profile->user?->first_name,
            $profile->user?->last_name,
        ])));

        try {
            $this->notificationService->notify(new PatientLimitReached(
                therapistUserId: $therapistUserId,
                fromUserId: $fromUserId,
                therapistName: $therapistName !== '' ? $therapistName : 'Therapist',
                currentCount: $currentCount,
                maxPatients: $maxPatients,
            ));
        } catch (Throwable $exception) {
            report($exception);

            Log::warning('Patient limit notification could not be created.', [
                'therapist_user_id' => $therapistUserId,
                'current_count' => $currentCount,
                'max_patients' => $maxPatients,
            ]);

            return false;
        }

        return true;
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}

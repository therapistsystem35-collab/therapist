<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Jobs\SendTherapistActivationWhatsAppJob;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Users\Services\UserAccountStatusService;
use RuntimeException;

final class ResendTherapistActivationAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AccountActivationService $activationService,
        private readonly UserAccountStatusService $userAccountStatus,
    ) {}

    /**
     * Reserves the activation send slot synchronously, then queues WhatsApp delivery.
     * Returns true when a WhatsApp job was queued (not when Meta has already accepted it).
     *
     * @throws RuntimeException
     */
    public function execute(ResendTherapistActivationData $data): bool
    {
        $profile = $this->therapistRepository->findById($data->therapistId);
        $user = $profile->user;

        if ($user === null) {
            throw new RuntimeException('Therapist has no linked user account.');
        }

        if ($user->hasClaimedAccount() || ! $this->userAccountStatus->canReceiveActivationResend($user)) {
            return false;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return false;
        }

        $this->activationService->assertActivationSendAllowed($user);

        $hadPriorSend = $this->activationService->hadPriorActivationSend($user);

        SendTherapistActivationWhatsAppJob::dispatch(
            (int) $user->id,
            $data->actorUserId,
            $hadPriorSend,
        )->afterCommit();

        return true;
    }
}

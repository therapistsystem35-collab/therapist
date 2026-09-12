<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
use RuntimeException;

final class ResendTherapistActivationAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAccountActivationService $activationService,
        private readonly SendTherapistActivationMessageAction $sendMessageAction,
        private readonly IAuditLogService $auditLogService,
        private readonly IUserAccountStatusService $userAccountStatus,
    ) {}

    /**
     * @throws MessageDeliveryException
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

        try {
            $sent = $this->sendMessageAction->execute($user);
        } catch (MessageDeliveryException $exception) {
            $this->activationService->releaseActivationSendSlot($user);

            throw $exception;
        }

        if (! $sent) {
            $this->activationService->releaseActivationSendSlot($user);

            $this->auditLogService->log(
                'therapist.activation_message_skipped_whatsapp_disabled',
                $user,
                $data->actorUserId,
                [],
                ['phone_last4' => substr($phone, -4)],
            );

            return false;
        }

        $this->auditLogService->log(
            $hadPriorSend ? 'therapist.activation_message_resent' : 'therapist.activation_message_sent',
            $user,
            $data->actorUserId,
            [],
            ['phone_last4' => substr($phone, -4)],
        );

        return true;
    }
}

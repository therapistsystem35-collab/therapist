<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Users\Services\UserAccountStatusService;
use RuntimeException;

final class ResendTherapistActivationAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AccountActivationService $activationService,
        private readonly SendTherapistActivationMessageAction $sendMessageAction,
        private readonly AuditLogService $auditLogService,
        private readonly UserAccountStatusService $userAccountStatus,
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
        $sentAction = $hadPriorSend ? 'therapist.activation_message_resent' : 'therapist.activation_message_sent';
        $receipt = new WhatsAppSendReceipt;
        $sentAudit = new WhatsAppQueuedAudit($sentAction, $user->getMorphClass(), (int) $user->id, $data->actorUserId, ['phone_last4' => substr($phone, -4)]);

        try {
            $sent = $this->sendMessageAction->execute($user, $sentAudit, $receipt);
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
            $receipt->wasQueued() ? 'therapist.activation_message_queued' : $sentAction,
            $user,
            $data->actorUserId,
            [],
            ['phone_last4' => substr($phone, -4)],
        );

        return true;
    }
}

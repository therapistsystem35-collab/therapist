<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

final class ResendTherapistActivationAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAccountActivationService $activationService,
        private readonly SendTherapistActivationMessageAction $sendMessageAction,
        private readonly IAuditLogService $auditLogService,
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

        if ($user->hasClaimedAccount() || ! $user->canReceiveActivationResend()) {
            return false;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return false;
        }

        $this->activationService->assertActivationSendAllowed($user);

        $hadPriorSend = $this->activationService->hadPriorActivationSend($user);
        $rateLimitKey = 'portal-activation:'.$user->id;

        try {
            $this->sendMessageAction->execute($user);
        } catch (MessageDeliveryException $exception) {
            RateLimiter::clear($rateLimitKey);

            throw $exception;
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

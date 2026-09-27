<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Routing;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Messages\Clinical\ClinicalMessageBuilder;
use App\Domains\Notifications\Messages\Discipline\Physio\PhysioMessageBuilder;
use App\Domains\Notifications\Messages\System\SystemMessageBuilder;
use App\Domains\Notifications\Recipients\AdminRecipientResolver;
use App\Domains\Notifications\Recipients\PatientRecipientResolver;
use App\Domains\Notifications\Recipients\RequestingUserRecipientResolver;
use App\Domains\Notifications\Recipients\TherapistRecipientResolver;
use App\Domains\Notifications\Routing\Rules\Discipline\PhysioNotificationRules;
use InvalidArgumentException;

final class NotificationRouter
{
    private readonly SystemMessageBuilder $systemChannel;

    private readonly ClinicalMessageBuilder $clinicalChannel;

    private readonly PhysioMessageBuilder $physioBuilder;

    private readonly PhysioNotificationRules $physioRules;

    /** @var array<string, object{resolve: callable}> */
    private array $resolvers;

    public function __construct()
    {
        $this->systemChannel = new SystemMessageBuilder;
        $this->clinicalChannel = new ClinicalMessageBuilder;
        $this->physioBuilder = new PhysioMessageBuilder;
        $this->physioRules = new PhysioNotificationRules;

        $this->resolvers = [
            'therapist' => new TherapistRecipientResolver,
            'admin' => new AdminRecipientResolver,
            'patient' => new PatientRecipientResolver,
            'requesting_user' => new RequestingUserRecipientResolver,
        ];
    }

    /**
     * @return list<CreateNotificationData>
     */
    public function resolve(NotifiableEvent $event): array
    {
        $roles = array_values(array_unique(array_merge(
            $this->systemChannel->roles($event),
            $this->clinicalChannel->roles($event),
            $this->physioRules->resolve($event),
        )));

        $builder = $this->builderForEvent($event);
        $notifications = [];

        foreach ($roles as $role) {
            $resolver = $this->resolvers[$role] ?? null;

            if ($resolver === null) {
                continue;
            }

            $toUserId = $resolver->resolve($event);

            if ($toUserId === null) {
                continue;
            }

            $message = $builder->build($event, $role);

            $notifications[] = new CreateNotificationData(
                type: $event->getType(),
                toUserId: $toUserId,
                fromUserId: $event->getFromUserId(),
                title: $message['title'],
                message: $message['message'],
                metadata: $event instanceof ProvidesNotificationMetadata ? $event->getMetadata() : null,
            );
        }

        return $notifications;
    }

    private function builderForEvent(NotifiableEvent $event): SystemMessageBuilder|ClinicalMessageBuilder|PhysioMessageBuilder
    {
        $type = $event->getType();

        if ($type instanceof SystemNotificationType) {
            return $this->systemChannel;
        }

        if ($type instanceof ClinicalNotificationType) {
            return $this->clinicalChannel;
        }

        if ($type instanceof PhysioNotificationType) {
            return $this->physioBuilder;
        }

        throw new InvalidArgumentException('Unsupported notification event type.');
    }
}

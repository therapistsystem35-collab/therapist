<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Routing;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Messages\Clinical\ClinicalMessageBuilder;
use App\Domains\Notifications\Messages\Discipline\Physio\PhysioMessageBuilder;
use App\Domains\Notifications\Messages\System\SystemMessageBuilder;
use App\Domains\Notifications\Recipients\RequestingUserRecipientResolver;
use App\Domains\Notifications\Recipients\AdminRecipientResolver;
use App\Domains\Notifications\Recipients\PatientRecipientResolver;
use App\Domains\Notifications\Recipients\TherapistRecipientResolver;
use App\Domains\Notifications\Routing\Rules\Clinical\ClinicalNotificationRules;
use App\Domains\Notifications\Routing\Rules\Discipline\PhysioNotificationRules;
use App\Domains\Notifications\Routing\Rules\System\SystemNotificationRules;
use InvalidArgumentException;

final class NotificationRouter
{
    /** @var list<object{resolve: callable}> */
    private array $rules;

    /** @var array<string, object{resolve: callable}> */
    private array $resolvers;

    /** @var array<string, object{build: callable}> */
    private array $messageBuilders;

    public function __construct()
    {
        $this->rules = [
            new SystemNotificationRules(),
            new ClinicalNotificationRules(),
            new PhysioNotificationRules(),
        ];

        $this->resolvers = [
            'therapist' => new TherapistRecipientResolver(),
            'admin'     => new AdminRecipientResolver(),
            'patient'   => new PatientRecipientResolver(),
            'requesting_user' => new RequestingUserRecipientResolver(),
        ];

        $this->messageBuilders = [
            'system'   => new SystemMessageBuilder(),
            'clinical' => new ClinicalMessageBuilder(),
            'physio'   => new PhysioMessageBuilder(),
        ];
    }

    /**
     * @return list<CreateNotificationData>
     */
    public function resolve(NotifiableEvent $event): array
    {
        $roles = [];

        foreach ($this->rules as $rule) {
            $roles = array_merge($roles, $rule->resolve($event));
        }

        $roles = array_values(array_unique($roles));
        $builderKey = $this->builderKeyForEvent($event);
        $builder = $this->messageBuilders[$builderKey];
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

    private function builderKeyForEvent(NotifiableEvent $event): string
    {
        $type = $event->getType();

        if ($type instanceof SystemNotificationType) {
            return 'system';
        }

        if ($type instanceof ClinicalNotificationType) {
            return 'clinical';
        }

        if ($type instanceof PhysioNotificationType) {
            return 'physio';
        }

        throw new InvalidArgumentException('Unsupported notification event type.');
    }
}

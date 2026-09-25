<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Messages\Discipline\Physio;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use InvalidArgumentException;

final class PhysioMessageBuilder
{
    /**
     * @return array{title: string, message: string}
     */
    public function build(NotifiableEvent $event, string $recipientRole): array
    {
        $type = $event->getType();

        if (! $type instanceof PhysioNotificationType) {
            throw new InvalidArgumentException('Event type is not a PhysioNotificationType.');
        }

        $payload = $event->getPayload();
        $patientName = (string) ($payload['patient_name'] ?? 'Patient');
        $sessionDate = (string) ($payload['session_date'] ?? '');
        $dueDate = (string) ($payload['due_date'] ?? '');

        return match ($type) {
            PhysioNotificationType::SESSION_COMPLETED => [
                'title'   => 'Session Completed',
                'message' => "A session for {$patientName} on {$sessionDate} has been completed.",
            ],
            PhysioNotificationType::EXERCISE_PLAN_ASSIGNED => [
                'title'   => 'Exercise Plan Assigned',
                'message' => "An exercise plan has been assigned to {$patientName}.",
            ],
            PhysioNotificationType::ASSESSMENT_DUE => [
                'title'   => 'Assessment Due',
                'message' => "An assessment for {$patientName} is due on {$dueDate}.",
            ],
        };
    }
}

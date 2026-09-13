<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Messages\Clinical;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use InvalidArgumentException;

final class ClinicalMessageBuilder
{
    /**
     * @return list<string>
     */
    public function roles(NotifiableEvent $event): array
    {
        if (! $event->getType() instanceof ClinicalNotificationType) {
            return [];
        }

        return ['therapist'];
    }

    /**
     * @return array{title: string, message: string}
     */
    public function build(NotifiableEvent $event, string $recipientRole): array
    {
        $type = $event->getType();

        if (! $type instanceof ClinicalNotificationType) {
            throw new InvalidArgumentException('Event type is not a ClinicalNotificationType.');
        }

        $payload = $event->getPayload();
        $patientName = (string) ($payload['patient_name'] ?? 'Patient');
        $caseTitle = (string) ($payload['case_title'] ?? 'Case');
        $daysInactive = (int) ($payload['days_inactive'] ?? 0);

        return match ($type) {
            ClinicalNotificationType::PATIENT_CREATED => [
                'title' => 'New Patient Added',
                'message' => "{$patientName} has been added to your patient list.",
            ],
            ClinicalNotificationType::PATIENT_PORTAL_ACTIVATED => [
                'title' => 'Patient Portal Activated',
                'message' => "{$patientName} has activated their patient portal.",
            ],
            ClinicalNotificationType::REPORTS_ACCESS_REQUESTED => [
                'title' => 'Reports Access Requested',
                'message' => "{$patientName} has requested access to their reports.",
            ],
            ClinicalNotificationType::CASE_OPENED => [
                'title' => 'New Case Opened',
                'message' => "A new case \"{$caseTitle}\" has been opened for {$patientName}.",
            ],
            ClinicalNotificationType::CASE_CLOSED => [
                'title' => 'Case Closed',
                'message' => "Case \"{$caseTitle}\" has been closed for {$patientName}.",
            ],
            ClinicalNotificationType::PATIENT_INACTIVITY => [
                'title' => 'Inactive Patient',
                'message' => "{$patientName} has not had a session in {$daysInactive} days.",
            ],
        };
    }
}

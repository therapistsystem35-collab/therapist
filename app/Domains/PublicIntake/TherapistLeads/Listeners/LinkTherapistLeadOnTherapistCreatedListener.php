<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Listeners;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\Therapists\Events\TherapistAccountCreated;

/**
 * When an admin creates a therapist whose normalized phone matches a lead,
 * records the conversion on the lead. Best effort: it never blocks creation.
 */
final class LinkTherapistLeadOnTherapistCreatedListener
{
    public function __construct(
        private readonly ITherapistLeadRepository $leads,
    ) {}

    public function handle(TherapistAccountCreated $event): void
    {
        try {
            $user = $event->user;
            $this->leads->linkConvertedUserByPhone(
                preg_replace('/\D+/', '', (string) ($user->phone ?? '')) ?? '',
                preg_replace('/\D+/', '', (string) ($user->phone_normalized ?? '')) ?? '',
                (int) $user->id,
            );
        } catch (\Throwable $exception) {
            try {
                SystemErrorReporter::report('therapist_lead.link_failed', 'warning', [
                    'user_id' => (int) $event->user->id,
                ], $exception);
            } catch (\Throwable) {
                // Reporting must never throw.
            }
        }
    }
}

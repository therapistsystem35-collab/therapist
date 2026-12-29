<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Events\TherapistTimezoneChanged;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistTimezoneAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UpdateTherapistTimezoneData $data): TherapistProfile
    {
        if (! TherapistTimezone::isSupported($data->timezone)) {
            throw ValidationException::withMessages([
                'formTimezone' => 'Please select a valid time zone.',
            ]);
        }

        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw ValidationException::withMessages([
                'therapistUserId' => 'Therapist profile not found.',
            ]);
        }

        $previous = TherapistTimezone::current($profile);
        $updated = $profile;

        if ($previous !== $data->timezone) {
            $updated = $this->therapistRepository->update($profile, [
                'timezone' => $data->timezone,
            ]);

            $this->auditLogService->log(
                AuditAction::TherapistTimezoneUpdated,
                $updated,
                actorId: $data->therapistUserId,
                oldValues: ['timezone' => $previous],
                newValues: ['timezone' => $data->timezone],
            );
        }

        // Appointment rows never change; their reminder and auto-close
        // instants follow the practice zone, so they are re-armed. Fired on an
        // unchanged save too: the re-arm is idempotent, and re-saving is how a
        // therapist retries one that failed after the zone was written.
        event(new TherapistTimezoneChanged(
            therapistUserId: $data->therapistUserId,
            previousTimezone: $previous,
            timezone: $data->timezone,
            actorId: $data->therapistUserId,
        ));

        return $updated;
    }
}

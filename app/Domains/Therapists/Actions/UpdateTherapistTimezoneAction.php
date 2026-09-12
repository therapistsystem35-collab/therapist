<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistTimezoneAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAuditLogService $auditLogService,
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

        if ($previous === $data->timezone) {
            return $profile;
        }

        $updated = $this->therapistRepository->update($profile, [
            'timezone' => $data->timezone,
        ]);

        $this->auditLogService->log(
            'therapist.timezone_updated',
            $updated,
            actorId: $data->therapistUserId,
            oldValues: ['timezone' => $previous],
            newValues: ['timezone' => $data->timezone],
        );

        return $updated;
    }
}

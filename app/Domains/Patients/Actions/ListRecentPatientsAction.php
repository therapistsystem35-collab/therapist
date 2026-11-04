<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\RecentPatientData;
use App\Domains\Patients\Interface\IRecentPatientsService;
use App\Filament\Physio\Patients\Pages\PatientProfile;

final class ListRecentPatientsAction
{
    public function __construct(
        private readonly IRecentPatientsService $recentPatientsService,
    ) {}

    /**
     * Recent patients with a profile URL built from a fresh encrypted id.
     *
     * @return list<RecentPatientData>
     */
    public function execute(int $therapistUserId): array
    {
        return array_map(
            static fn (RecentPatientData $patient): RecentPatientData => $patient->withProfileUrl(
                PatientProfile::getUrl(['patient_id' => EncryptedId::encode($patient->id)], panel: 'physio'),
            ),
            $this->recentPatientsService->list($therapistUserId),
        );
    }
}

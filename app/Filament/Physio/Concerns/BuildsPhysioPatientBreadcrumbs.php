<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;

trait BuildsPhysioPatientBreadcrumbs
{
    /**
     * @return array{label: string, url: string|null}
     */
    protected function patientsListBreadcrumbItem(): array
    {
        return [
            'label' => 'Patients',
            'url' => PatientsList::getUrl(panel: 'physio'),
        ];
    }

    /**
     * @return array{label: string, url: string|null}
     */
    protected function patientProfileBreadcrumbItem(Patient $patient, string $encryptedPatientId): array
    {
        return [
            'label' => PatientPresenter::fullName($patient),
            'url' => PatientProfile::getUrl(['patient_id' => $encryptedPatientId], panel: 'physio'),
        ];
    }

    /**
     * @return array{label: string, url: string|null}
     */
    protected function patientCaseBreadcrumbItem(Injury $case, string $encryptedPatientId, string $encryptedCaseId): array
    {
        return [
            'label' => $case->title ?? 'Case',
            'url' => PatientCaseDetail::getUrl([
                'patient_id' => $encryptedPatientId,
                'case_id' => $encryptedCaseId,
            ], panel: 'physio'),
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientProfilePageBreadcrumbItems(Patient $patient): array
    {
        return [
            $this->patientsListBreadcrumbItem(),
            [
                'label' => PatientPresenter::fullName($patient),
                'url' => null,
            ],
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientSectionPageBreadcrumbItems(Patient $patient, string $encryptedPatientId, string $currentLabel): array
    {
        return [
            $this->patientsListBreadcrumbItem(),
            $this->patientProfileBreadcrumbItem($patient, $encryptedPatientId),
            [
                'label' => $currentLabel,
                'url' => null,
            ],
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientCasesPageBreadcrumbItems(Patient $patient, string $encryptedPatientId): array
    {
        return [
            $this->patientsListBreadcrumbItem(),
            $this->patientProfileBreadcrumbItem($patient, $encryptedPatientId),
            [
                'label' => 'Cases',
                'url' => null,
            ],
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientCaseDetailPageBreadcrumbItems(
        Patient $patient,
        Injury $case,
        string $encryptedPatientId,
        string $encryptedCaseId,
    ): array {
        return [
            $this->patientsListBreadcrumbItem(),
            $this->patientProfileBreadcrumbItem($patient, $encryptedPatientId),
            [
                'label' => $case->title ?? 'Case Detail',
                'url' => null,
            ],
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientSessionDetailPageBreadcrumbItems(
        Patient $patient,
        Injury $case,
        string $encryptedPatientId,
        string $encryptedCaseId,
        string $sessionLabel,
    ): array {
        return [
            $this->patientsListBreadcrumbItem(),
            $this->patientProfileBreadcrumbItem($patient, $encryptedPatientId),
            $this->patientCaseBreadcrumbItem($case, $encryptedPatientId, $encryptedCaseId),
            [
                'label' => $sessionLabel,
                'url' => null,
            ],
        ];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    protected function patientCaseSectionPageBreadcrumbItems(
        Patient $patient,
        Injury $case,
        string $encryptedPatientId,
        string $encryptedCaseId,
        string $currentLabel,
    ): array {
        return [
            $this->patientsListBreadcrumbItem(),
            $this->patientProfileBreadcrumbItem($patient, $encryptedPatientId),
            $this->patientCaseBreadcrumbItem($case, $encryptedPatientId, $encryptedCaseId),
            [
                'label' => $currentLabel,
                'url' => null,
            ],
        ];
    }
}

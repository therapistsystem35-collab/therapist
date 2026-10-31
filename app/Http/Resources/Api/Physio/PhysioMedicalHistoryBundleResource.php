<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @property-read Patient $resource
 */
final class PhysioMedicalHistoryBundleResource extends JsonResource
{
    /**
     * @param  Collection<int, MedicalHistory>  $chronic
     * @param  Collection<int, MedicalHistory>  $allergies
     * @param  Collection<int, SurgicalHistory>  $surgical
     * @param  Collection<int, PreviousRehabilation>  $rehab
     * @param  Collection<int, MedicationHistory>  $medications
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $chronic,
        private readonly Collection $allergies,
        private readonly Collection $surgical,
        private readonly Collection $rehab,
        private readonly Collection $medications,
        private readonly int $chronicTotal,
        private readonly int $allergyTotal,
        private readonly int $surgicalTotal,
        private readonly int $rehabTotal,
        private readonly int $medicationTotal,
    ) {
        parent::__construct($patient);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;

        return [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'sleep_pattern' => $patient->sleep_pattern !== null ? (string) $patient->sleep_pattern : null,
            'counts' => [
                'chronic' => $this->chronicTotal,
                'allergy' => $this->allergyTotal,
                'surgical' => $this->surgicalTotal,
                'rehab' => $this->rehabTotal,
                'medications' => $this->medicationTotal,
            ],
            'chronic' => $this->chronic->map(fn (MedicalHistory $row): array => $this->mapChronic($row))->values()->all(),
            'allergies' => $this->allergies->map(fn (MedicalHistory $row): array => $this->mapAllergy($row))->values()->all(),
            'surgical' => $this->surgical->map(fn (SurgicalHistory $row): array => $this->mapSurgical($row))->values()->all(),
            'rehab' => $this->rehab->map(fn (PreviousRehabilation $row): array => $this->mapRehab($row))->values()->all(),
            'medications' => $this->medications->map(fn (MedicationHistory $row): array => $this->mapMedication($row))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapChronic(MedicalHistory $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->chronic_disease ?? ''),
            'since' => $row->since?->format('Y-m-d'),
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAllergy(MedicalHistory $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->allergies ?? ''),
            'since' => $row->since?->format('Y-m-d'),
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSurgical(SurgicalHistory $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'surgery_name' => (string) ($row->surgery_name ?? ''),
            'surgery_date' => $row->surgery_date?->format('Y-m-d'),
            'hospital' => $row->hospital !== null ? (string) $row->hospital : null,
            'surgeon' => $row->surgeon !== null ? (string) $row->surgeon : null,
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRehab(PreviousRehabilation $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'condition' => (string) ($row->condition ?? ''),
            'treatment_type' => $row->treatment_type !== null ? (string) $row->treatment_type : null,
            'duration' => $row->duration !== null ? (string) $row->duration : null,
            'clinic' => $row->clinic !== null ? (string) $row->clinic : null,
            'notes' => $row->notes !== null ? (string) $row->notes : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMedication(MedicationHistory $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => (string) ($row->medicationm_name ?? ''),
            'dosage' => $row->dosage !== null ? (string) $row->dosage : null,
            'frequency' => $row->frequency !== null ? (string) $row->frequency : null,
            'start_date' => $row->start_date?->format('Y-m-d'),
            'end_date' => $row->end_date?->format('Y-m-d'),
        ];
    }
}

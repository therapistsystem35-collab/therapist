<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientRecord;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Physio medical history (F9): chronic conditions, allergies, rehabilitation, surgeries, chronic
 * medication and the patient's documents. Record ids are EncryptedIds.
 *
 * @mixin Patient
 */
final class MedicalHistoryResource extends JsonResource
{
    /**
     * @param  Collection<int, MedicalHistory>  $history  chronic conditions and allergies
     * @param  Collection<int, PreviousRehabilation>  $rehab
     * @param  Collection<int, SurgicalHistory>  $surgical
     * @param  Collection<int, MedicationHistory>  $medications
     * @param  Collection<int, PatientDocument>  $documents
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $history,
        private readonly Collection $rehab,
        private readonly Collection $surgical,
        private readonly Collection $medications,
        private readonly Collection $documents,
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
            'name' => $patient->fullName(),
            'sleep_pattern' => $patient->sleep_pattern,
            'categories' => PatientDocumentRecordRules::CATEGORIES,
            'chronic' => $this->history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->chronic_disease))
                ->map(fn (MedicalHistory $row): array => $this->named($row, (string) $row->chronic_disease))
                ->values()->all(),
            'allergies' => $this->history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->allergies))
                ->map(fn (MedicalHistory $row): array => $this->named($row, (string) $row->allergies))
                ->values()->all(),
            'rehab' => $this->rehab->map(static fn (PreviousRehabilation $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'condition' => (string) $row->condition,
                'treatment_type' => $row->treatment_type,
                'duration' => $row->duration,
                'clinic' => $row->clinic,
                'notes' => $row->notes,
            ])->values()->all(),
            'surgical' => $this->surgical->map(fn (SurgicalHistory $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'name' => (string) $row->surgery_name,
                'date' => $this->date($row->surgery_date),
                'date_label' => $this->label($row->surgery_date),
                'hospital' => $row->hospital,
                'surgeon' => $row->surgeon,
                'notes' => $row->notes,
            ])->values()->all(),
            'medications' => $this->medications->map(fn (MedicationHistory $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'name' => (string) $row->medicationm_name,
                'dosage' => $row->dosage,
                'frequency' => $row->frequency,
                'start_date' => $this->date($row->start_date),
                'end_date' => $this->date($row->end_date),
                'start_label' => $this->label($row->start_date),
                'end_label' => $this->label($row->end_date),
            ])->values()->all(),
            'documents' => $this->documents->map(static fn (PatientDocument $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'file_name' => (string) $row->file_name,
                'stem' => pathinfo((string) $row->file_name, PATHINFO_FILENAME),
                'category' => $row->category,
                'file_type' => $row->file_type,
                'size' => $row->displayFileSize(),
                'date' => $row->created_at?->format(DisplayDate::FORMAT),
            ])->values()->all(),
        ];
    }

    /**
     * @return array{id: string, name: string, since: string|null, since_label: string|null, notes: string|null}
     */
    private function named(MedicalHistory $row, string $name): array
    {
        return [
            'id' => EncryptedId::encode((int) $row->id),
            'name' => $name,
            'since' => $this->date($row->since),
            'since_label' => $this->label($row->since),
            'notes' => $row->notes,
        ];
    }

    private function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d') : null;
    }

    private function label(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format(DisplayDate::FORMAT) : null;
    }
}

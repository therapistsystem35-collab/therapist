<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/patients/{patient}/medical-history: the history page of one patient. */
#[MapOutputName(SnakeCaseMapper::class)]
final class MedicalHistoryData extends Data
{
    /**
     * @param  list<string>  $categories  document categories
     * @param  list<MedicalConditionData>  $chronic
     * @param  list<MedicalConditionData>  $allergies
     * @param  list<RehabHistoryData>  $rehab
     * @param  list<SurgeryHistoryData>  $surgical
     * @param  list<MedicationHistoryData>  $medications
     * @param  list<MedicalDocumentData>  $documents
     */
    public function __construct(
        public string $name,
        public ?string $sleepPattern,
        public array $categories,
        public array $chronic,
        public array $allergies,
        public array $rehab,
        public array $surgical,
        public array $medications,
        public array $documents,
    ) {}

    /**
     * @param  Collection<int, MedicalHistory>  $history  chronic conditions and allergies
     * @param  Collection<int, PreviousRehabilation>  $rehab
     * @param  Collection<int, SurgicalHistory>  $surgical
     * @param  Collection<int, MedicationHistory>  $medications
     * @param  Collection<int, PatientDocument>  $documents
     */
    public static function forPatient(
        Patient $patient,
        Collection $history,
        Collection $rehab,
        Collection $surgical,
        Collection $medications,
        Collection $documents,
    ): self {
        return new self(
            name: $patient->fullName(),
            sleepPattern: $patient->sleep_pattern,
            categories: PatientDocumentRecordRules::CATEGORIES,
            chronic: $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->chronic_disease))
                ->map(static fn (MedicalHistory $row): MedicalConditionData => MedicalConditionData::forRow($row, (string) $row->chronic_disease))
                ->values()->all(),
            allergies: $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->allergies))
                ->map(static fn (MedicalHistory $row): MedicalConditionData => MedicalConditionData::forRow($row, (string) $row->allergies))
                ->values()->all(),
            rehab: $rehab->map(RehabHistoryData::forRow(...))->values()->all(),
            surgical: $surgical->map(SurgeryHistoryData::forRow(...))->values()->all(),
            medications: $medications->map(MedicationHistoryData::forRow(...))->values()->all(),
            documents: $documents->map(MedicalDocumentData::forRow(...))->values()->all(),
        );
    }
}

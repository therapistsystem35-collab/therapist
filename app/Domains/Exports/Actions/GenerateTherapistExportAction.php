<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Support\TherapistExportZipBuilder;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Produces the full ZIP export for a therapist's patients and uploads it to R2.
 * Assumes the caller (the queued job) handles failure status/notification —
 * any exception here is left to propagate so the job can mark the request
 * failed and audit/notify accordingly.
 */
final class GenerateTherapistExportAction
{
    private const int CHUNK_SIZE = 50;

    private const int RETENTION_HOURS = 48;

    private const int PATIENT_LOOP_PROGRESS_CAP = 95;

    public function __construct(
        private readonly IPatientDocumentService $patientDocumentService,
        private readonly ExportPatientRecordAction $exportPatientRecordAction,
        private readonly RenderTherapistExportCaseReportAction $renderCaseReportAction,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(TherapistExportRequest $request): void
    {
        $therapistId = (int) $request->therapist_id;
        $generatedBy = $request->requestedByUser?->fullName() ?: 'Admin';
        $totalPatients = Patient::query()->where('therapist_id', $therapistId)->count();

        $request->forceFill([
            'status' => TherapistExportStatus::Generating,
            'progress_percent' => 0,
            'current_step' => 'Starting export...',
            'total_patients' => $totalPatients,
            'patients_processed' => 0,
            'export_started_at' => now(),
        ])->save();

        $zip = new TherapistExportZipBuilder;
        $zip->ensureCsvHeader('patients', [
            'patient_id', 'file_no', 'first_name', 'last_name',
            'date_of_birth', 'gender', 'phone', 'email', 'is_active', 'first_visit_date',
        ]);
        $zip->ensureCsvHeader('cases', [
            'case_id', 'patient_id', 'title', 'status', 'body_area', 'severity', 'injury_date', 'end_date',
        ]);
        $zip->ensureCsvHeader('sessions', [
            'session_id', 'case_id', 'patient_id', 'session_date',
            'duration_minutes', 'pain_level_before', 'pain_level_after',
        ]);

        $patientCount = 0;

        try {
            Patient::query()
                ->where('therapist_id', $therapistId)
                ->orderBy('id')
                ->chunkById(self::CHUNK_SIZE, function (Collection $patients) use ($zip, $therapistId, $generatedBy, $totalPatients, $request, &$patientCount): void {
                    $patients->load([
                        'user',
                        'medicationHistory' => static fn ($q) => $q->orderByDesc('start_date')->orderByDesc('id'),
                        'medicalHistory' => static fn ($q) => $q->orderByDesc('id'),
                        'surgicalHistory' => static fn ($q) => $q->orderByDesc('surgery_date')->orderByDesc('id'),
                        'previousRehabilation' => static fn ($q) => $q->orderByDesc('id'),
                        'injuries' => static fn ($q) => $q
                            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                            ->orderByDesc('id'),
                        'injuries.workoutSessions' => static fn ($q) => $q->orderBy('session_date')->orderBy('id'),
                        'injuries.workoutSessions.sessionExercises.exercise',
                        'injuries.formEntries.template',
                        'injuries.formEntries.answers.templateField',
                        'injuries.lifestyles',
                        'injuries.psychologicalRecords',
                    ]);

                    foreach ($patients as $patient) {
                        $patientCount++;
                        $this->exportPatient($patient, $therapistId, $generatedBy, $zip);

                        $progressPercent = $totalPatients > 0
                            ? min(self::PATIENT_LOOP_PROGRESS_CAP, (int) round(($patientCount / $totalPatients) * 100))
                            : self::PATIENT_LOOP_PROGRESS_CAP;

                        $request->forceFill([
                            'progress_percent' => $progressPercent,
                            'current_step' => "Processing patient {$patientCount} of {$totalPatients}",
                            'patients_processed' => $patientCount,
                        ])->save();
                    }
                });
        } catch (Throwable $exception) {
            // Local temp state must never be left behind on disk if generation fails mid-way.
            @unlink($zip->finish());
            throw $exception;
        }

        $request->forceFill([
            'progress_percent' => self::PATIENT_LOOP_PROGRESS_CAP,
            'current_step' => 'Uploading export...',
        ])->save();

        $localZipPath = $zip->finish();

        try {
            $timestamp = now()->format('Ymd_His');
            $r2Path = R2PathBuilder::therapistExportPath($therapistId, $timestamp);

            $stream = fopen($localZipPath, 'r');

            if ($stream === false) {
                throw new RuntimeException('Could not open generated export zip for upload.');
            }

            PatientDocumentStorage::disk()->put($r2Path, $stream, 'private');

            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            @unlink($localZipPath);
        }

        $request->forceFill([
            'status' => TherapistExportStatus::Ready,
            'generated_at' => now(),
            'expires_at' => now()->addHours(self::RETENTION_HOURS),
            'r2_path' => $r2Path,
            'patient_count' => $patientCount,
            'progress_percent' => 100,
            'current_step' => null,
        ])->save();

        $this->auditLogService->log(
            'therapist.export_generated',
            $request,
            (int) $request->requested_by,
            [],
            [
                'therapist_id' => $therapistId,
                'patient_count' => $patientCount,
            ],
        );
    }

    private function exportPatient(Patient $patient, int $therapistId, string $generatedBy, TherapistExportZipBuilder $zip): void
    {
        $user = $patient->user;
        $folder = TherapistExportZipBuilder::patientFolderName($patient);

        // Note: Patient::is_active is a computed accessor (queries injuries() fresh
        // on every access) — use the already eager-loaded injuries collection
        // instead, or this triggers one extra query per patient in the loop.
        $isActive = $patient->injuries->contains(static fn ($injury): bool => $injury->status === 'active');

        $zip->addCsvRow('patients', [
            $patient->id,
            $patient->file_no,
            $user?->first_name,
            $user?->last_name,
            $user?->date_of_birth,
            $user?->gender,
            $user?->phone,
            $user?->email,
            $isActive ? '1' : '0',
            $patient->first_visit_date,
        ]);

        $intakePdf = $this->exportPatientRecordAction->execute($patient, [
            'personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation',
        ], $generatedBy)->output();

        $zip->addPatientFile($folder, 'Clinical_Data/clinical_intake.pdf', $intakePdf);
        $zip->addPatientJson($folder, 'Clinical_Data/patient_data.json', $this->buildPatientJsonData($patient, $isActive));

        foreach ($patient->injuries as $index => $case) {
            $case->setRelation('patient', $patient);

            $zip->addCsvRow('cases', [
                $case->id,
                $patient->id,
                $case->title,
                $case->status,
                $case->body_area,
                $case->severity,
                $case->injury_date,
                $case->end_date,
            ]);

            $casePdf = $this->renderCaseReportAction->execute($case, $generatedBy)->output();
            $label = Str::slug((string) ($case->title ?: $case->body_area ?: 'case'));
            $zip->addPatientFile(
                $folder,
                'Cases/'.TherapistExportZipBuilder::caseFileName($index + 1, $label),
                $casePdf,
            );

            foreach ($case->workoutSessions as $session) {
                $zip->addCsvRow('sessions', [
                    $session->id,
                    $case->id,
                    $patient->id,
                    $session->session_date,
                    $session->duration_minutes,
                    $session->pain_level_before,
                    $session->pain_level_after,
                ]);
            }
        }

        $this->exportPatientDocuments($patient, $therapistId, $folder, $zip);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPatientJsonData(Patient $patient, bool $isActive): array
    {
        $user = $patient->user;

        return [
            'patient' => [
                'id' => $patient->id,
                'file_no' => $patient->file_no,
                'first_name' => $user?->first_name,
                'last_name' => $user?->last_name,
                'date_of_birth' => $user?->date_of_birth !== null ? (string) $user->date_of_birth : null,
                'gender' => $user?->gender,
                'phone' => $user?->phone,
                'email' => $user?->email,
                'is_active' => $isActive,
                'first_visit_date' => $patient->first_visit_date !== null ? (string) $patient->first_visit_date : null,
            ],
            'referral' => [
                'referred_by' => $patient->reffered_by,
                'referred_date' => $patient->referred_date !== null ? (string) $patient->referred_date : null,
                'diagnosis' => $patient->diagnosis,
                'pmh' => $patient->pmh,
                'family_history' => $patient->family_history,
                'general_health_status' => $patient->general_health_status,
                'insurance_provider' => $patient->insurance_provider,
                'insurance_holder_name' => $patient->insurance_holder_name,
                'insurance_phone' => $patient->insurance_phone,
            ],
            'medications' => $patient->medicationHistory->map(static fn ($medication): array => [
                'name' => $medication->medicationm_name,
                'dosage' => $medication->dosage,
                'frequency' => $medication->frequency,
                'start_date' => $medication->start_date !== null ? (string) $medication->start_date : null,
                'end_date' => $medication->end_date !== null ? (string) $medication->end_date : null,
            ])->all(),
            'medical_history' => $patient->medicalHistory->map(static fn ($history): array => [
                'chronic_disease' => $history->chronic_disease,
                'allergies' => $history->allergies,
                'since' => $history->since !== null ? (string) $history->since : null,
                'notes' => $history->notes,
            ])->all(),
            'surgical_history' => $patient->surgicalHistory->map(static fn ($surgery): array => [
                'surgery_name' => $surgery->surgery_name,
                'surgery_date' => $surgery->surgery_date !== null ? (string) $surgery->surgery_date : null,
                'hospital' => $surgery->hospital,
                'surgeon' => $surgery->surgeon,
                'notes' => $surgery->notes,
            ])->all(),
            'rehabilitation' => $patient->previousRehabilation->map(static fn ($rehab): array => [
                'condition' => $rehab->condition,
                'treatment_type' => $rehab->treatment_type,
                'duration' => $rehab->duration,
                'clinic' => $rehab->clinic,
                'notes' => $rehab->notes,
            ])->all(),
            'cases' => $patient->injuries->map(static fn ($case): array => [
                'id' => $case->id,
                'title' => $case->title,
                'status' => $case->status,
                'body_area' => $case->body_area,
                'severity' => $case->severity,
                'diagnosis' => $case->diagnose,
                'cause' => $case->cause,
                'notes' => $case->notes,
                'injury_date' => $case->injury_date !== null ? (string) $case->injury_date : null,
                'end_date' => $case->end_date !== null ? (string) $case->end_date : null,
                'sessions' => $case->workoutSessions->map(static fn ($session): array => [
                    'id' => $session->id,
                    'session_date' => $session->session_date !== null ? (string) $session->session_date : null,
                    'duration_minutes' => $session->duration_minutes,
                    'pain_level_before' => $session->pain_level_before,
                    'pain_level_after' => $session->pain_level_after,
                    'progression_evaluation' => $session->progression_evaluation,
                    'notes' => $session->notes,
                ])->all(),
            ])->all(),
        ];
    }

    private function exportPatientDocuments(Patient $patient, int $therapistId, string $folder, TherapistExportZipBuilder $zip): void
    {
        $documents = $this->patientDocumentService->listForPatientAndTherapist(
            (int) $patient->user_id,
            $therapistId,
        );

        foreach ($documents as $document) {
            try {
                $path = PatientDocumentStorage::normalizePath($document->file_path);

                if ($path === '' || ! PatientDocumentStorage::disk()->exists($path)) {
                    continue;
                }

                $stream = PatientDocumentStorage::disk()->readStream($path);

                if ($stream === null) {
                    continue;
                }

                $zip->addPatientDocumentStream($folder, (string) $document->file_name, $stream);
            } catch (Throwable $exception) {
                Log::warning('Therapist export: skipped one document that could not be read.', [
                    'patient_document_id' => $document->id,
                    'exception_class' => $exception::class,
                    'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                ]);
            }
        }
    }
}

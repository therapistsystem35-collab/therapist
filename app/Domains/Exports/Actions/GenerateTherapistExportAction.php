<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Support\PatientRecordExportLimits;
use App\Domains\Exports\Support\SharedExportLifecycle;
use App\Domains\Exports\Support\TherapistExportZipBuilder;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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

    private const int PATIENT_LOOP_PROGRESS_CAP = 95;

    /** Persist progress every N patients (plus first + end-of-chunk). */
    private const int PROGRESS_SAVE_EVERY = 10;

    public function __construct(
        private readonly PatientDocumentService $patientDocumentService,
        private readonly ExportPatientRecordAction $exportPatientRecordAction,
        private readonly RenderTherapistExportCaseReportAction $renderCaseReportAction,
        private readonly AuditLogService $auditLogService,
        private readonly SharedExportLifecycle $exportLifecycle,
    ) {}

    public function execute(TherapistExportRequest $request): void
    {
        $therapistId = (int) $request->therapist_id;
        $generatedBy = ($request->requestedByUser?->fullName() ?? '') ?: 'Admin';
        $totalPatients = Patient::query()->where('therapist_id', $therapistId)->count();

        $this->exportLifecycle->markGenerating($request, [
            'progress_percent' => 0,
            'current_step' => 'Starting export...',
            'total_patients' => $totalPatients,
            'patients_processed' => 0,
            'export_started_at' => now(),
        ]);

        $zip = new TherapistExportZipBuilder;
        $zip->ensureCsvHeader('patients', [
            'patient_id', 'file_no', 'first_name', 'last_name',
            'date_of_birth', 'gender', 'phone', 'email', 'is_active', 'first_visit_date',
        ]);
        $zip->ensureCsvHeader('cases', [
            'case_id', 'patient_id', 'title', 'status', 'body_area', 'severity', 'injury_date', 'end_date',
            'discharge_summary', 'pain_points',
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
                        'medicationHistory' => static fn ($q) => $q
                            ->orderByDesc('start_date')
                            ->orderByDesc('id')
                            ->limit(PatientRecordExportLimits::MAX_HISTORY_ROWS),
                        'medicalHistory' => static fn ($q) => $q
                            ->orderByDesc('id')
                            ->limit(PatientRecordExportLimits::MAX_HISTORY_ROWS),
                        'surgicalHistory' => static fn ($q) => $q
                            ->orderByDesc('surgery_date')
                            ->orderByDesc('id')
                            ->limit(PatientRecordExportLimits::MAX_HISTORY_ROWS),
                        'previousRehabilation' => static fn ($q) => $q
                            ->orderByDesc('id')
                            ->limit(PatientRecordExportLimits::MAX_HISTORY_ROWS),
                        'injuries' => static fn ($q) => $q
                            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                            ->orderByDesc('id')
                            ->limit(PatientRecordExportLimits::MAX_CASES),
                        'injuries.painPoints',
                        // Nested case graph: one eager load per chunk (not N+1 per injury).
                        // Eloquent hasMany limits are global, so cap per injury in PHP below.
                        'injuries.workoutSessions' => static fn ($q) => $q
                            ->orderBy('session_date')
                            ->orderBy('id'),
                        'injuries.workoutSessions.sessionExercises.exercise',
                        'injuries.formEntries',
                        'injuries.formEntries.template',
                        'injuries.formEntries.answers.templateField',
                        'injuries.lifestyles',
                        'injuries.psychologicalRecords',
                    ]);

                    foreach ($patients as $patient) {
                        $this->capInjuryExportRelations($patient);
                    }

                    $chunkLastIndex = $patients->count() - 1;

                    foreach ($patients as $index => $patient) {
                        $patientCount++;
                        $this->exportPatient($patient, $therapistId, $generatedBy, $zip);

                        $isLastInChunk = $index === $chunkLastIndex;
                        if ($this->shouldPersistProgress($patientCount, $isLastInChunk)) {
                            $progressPercent = $totalPatients > 0
                                ? min(self::PATIENT_LOOP_PROGRESS_CAP, (int) round(($patientCount / $totalPatients) * 100))
                                : self::PATIENT_LOOP_PROGRESS_CAP;

                            $request->forceFill([
                                'progress_percent' => $progressPercent,
                                'current_step' => "Processing patient {$patientCount} of {$totalPatients}",
                                'patients_processed' => $patientCount,
                            ])->save();
                        }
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
        $timestamp = now()->format('Ymd_His');
        $r2Path = R2PathBuilder::therapistExportPath($therapistId, $timestamp);

        $this->exportLifecycle->completeWithLocalFile($request, $r2Path, $localZipPath, [
            'patient_count' => $patientCount,
            'progress_percent' => 100,
            'current_step' => null,
        ]);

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

    private function shouldPersistProgress(int $patientCount, bool $isLastInChunk): bool
    {
        return $patientCount === 1
            || $isLastInChunk
            || ($patientCount % self::PROGRESS_SAVE_EVERY === 0);
    }

    /**
     * Apply per-case caps after chunk eager-load. HasMany `limit()` on nested
     * eager loads is global across parents, so we truncate in PHP instead.
     */
    private function capInjuryExportRelations(Patient $patient): void
    {
        foreach ($patient->injuries as $injury) {
            if ($injury->relationLoaded('workoutSessions')
                && $injury->workoutSessions->count() > PatientRecordExportLimits::MAX_SESSIONS_PER_CASE
            ) {
                $injury->setRelation(
                    'workoutSessions',
                    $injury->workoutSessions->take(PatientRecordExportLimits::MAX_SESSIONS_PER_CASE)->values(),
                );
            }

            if ($injury->relationLoaded('formEntries')
                && $injury->formEntries->count() > PatientRecordExportLimits::MAX_FORM_ENTRIES_PER_CASE
            ) {
                $injury->setRelation(
                    'formEntries',
                    $injury->formEntries->take(PatientRecordExportLimits::MAX_FORM_ENTRIES_PER_CASE)->values(),
                );
            }
        }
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
            self::formatCsvDate($user?->date_of_birth),
            $user?->gender,
            $user?->phone,
            $user?->email,
            $isActive ? '1' : '0',
            self::formatCsvDate($patient->first_visit_date),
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
                self::formatCsvDate($case->injury_date),
                self::formatCsvDate($case->end_date),
                $case->discharge_summary,
                self::formatCsvPainPoints($case->painPoints),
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
                    self::formatCsvDate($session->session_date),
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
                'date_of_birth' => self::formatCsvDate($user?->date_of_birth),
                'gender' => $user?->gender,
                'phone' => $user?->phone,
                'email' => $user?->email,
                'is_active' => $isActive,
                'first_visit_date' => self::formatCsvDate($patient->first_visit_date),
            ],
            'referral' => [
                'referral_diagnosis' => $patient->diagnosis,
                'family_history' => $patient->family_history,
                'reffered_by' => $patient->reffered_by,
                'referred_date' => self::formatCsvDate($patient->referred_date),
                'chief_complaint' => $patient->note,
                'past_medical_history' => $patient->pmh,
                'general_health_status' => $patient->general_health_status,
                'insurance_provider' => $patient->insurance_provider,
                'insurance_holder_name' => $patient->insurance_holder_name,
                'insurance_phone' => $patient->insurance_phone,
            ],
            'medications' => $patient->medicationHistory->map(static fn ($medication): array => [
                'name' => $medication->medicationm_name,
                'dosage' => $medication->dosage,
                'frequency' => $medication->frequency,
                'start_date' => self::formatCsvDate($medication->start_date),
                'end_date' => self::formatCsvDate($medication->end_date),
            ])->all(),
            'medical_history' => $patient->medicalHistory->map(static fn ($history): array => [
                'chronic_disease' => $history->chronic_disease,
                'allergies' => $history->allergies,
                'since' => self::formatCsvDate($history->since),
                'notes' => $history->notes,
            ])->all(),
            'surgical_history' => $patient->surgicalHistory->map(static fn ($surgery): array => [
                'surgery_name' => $surgery->surgery_name,
                'surgery_date' => self::formatCsvDate($surgery->surgery_date),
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
                'referred_by_dr' => $case->referred_by_dr,
                'date_of_referral' => self::formatCsvDate($case->date_of_referral),
                'referral_diagnosis' => $case->referral_diagnosis,
                'chief_complaint' => $case->chief_complaint,
                'past_medical_history' => $case->past_medical_history,
                'family_history' => $case->family_history,
                'general_health_status' => $case->general_health_status,
                'referral_medication' => $case->referral_medication,
                'activities_personal' => $case->activities_personal,
                'activities_work' => $case->activities_work,
                'activities_devices' => $case->activities_devices,
                'cause' => $case->cause,
                'notes' => $case->notes,
                'discharge_summary' => $case->discharge_summary,
                'injury_date' => self::formatCsvDate($case->injury_date),
                'end_date' => self::formatCsvDate($case->end_date),
                'pain_points' => $case->painPoints->map(static fn ($point): array => [
                    'x' => (float) $point->x,
                    'y' => (float) $point->y,
                    'severity' => $point->severity,
                ])->all(),
                'sessions' => $case->workoutSessions->map(static fn ($session): array => [
                    'id' => $session->id,
                    'session_date' => self::formatCsvDate($session->session_date),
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

    /**
     * Eloquent `date` casts are Carbon instances — interpolating them
     * directly into a CSV/JSON value falls back to Carbon's __toString(),
     * which renders "Y-m-d H:i:s" (a spurious midnight timestamp) instead
     * of a clean date.
     */
    private static function formatCsvDate(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        return $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d')
            : (string) $date;
    }

    /**
     * Flattens a case's pain-map points into one CSV/JSON-friendly cell.
     * The visual body map itself isn't reproduced here — dompdf export has
     * no compositing step for the marker image, so this favors keeping the
     * underlying coordinate/severity data present over guessing at a body
     * region label.
     *
     * @param  iterable<int, \App\Domains\Injuries\Models\PainPoint>  $painPoints
     */
    private static function formatCsvPainPoints(iterable $painPoints): string
    {
        $formatted = [];

        foreach ($painPoints as $point) {
            $formatted[] = sprintf(
                'x=%.4f,y=%.4f,severity=%s',
                (float) $point->x,
                (float) $point->y,
                (string) $point->severity,
            );
        }

        return implode('; ', $formatted);
    }
}

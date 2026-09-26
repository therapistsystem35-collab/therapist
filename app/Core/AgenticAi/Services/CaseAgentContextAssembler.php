<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use DateTimeInterface;
use Illuminate\Support\Collection;

final class CaseAgentContextAssembler
{
    public function __construct(
        private readonly MedicalHistoryService $medicalHistoryService,
        private readonly MedicationService $medicationService,
        private readonly SurgicalHistoryService $surgicalHistoryService,
        private readonly RehabilitationService $rehabilitationService,
        private readonly SessionService $sessionService,
        private readonly FormEntryService $formEntryService,
    ) {}

    /**
     * Full per-case clinical payload for the agent. Documents are omitted.
     *
     * @return array{
     *     patient_id: int,
     *     case_id: int,
     *     patient_main: array<string, mixed>,
     *     subjective: array<string, mixed>,
     *     health_profile: array<string, mixed>,
     *     case: array<string, mixed>,
     *     case_assessments_templates: list<array<string, mixed>>,
     *     sessions: list<array<string, mixed>>
     * }
     */
    public function assemble(Patient $patient, Injury $case): array
    {
        $patient->loadMissing('user');
        $patientUserId = (int) $patient->user_id;
        $sessions = $this->sessionService->listFullDetailsForCase((int) $case->id);
        $sessionIds = $sessions
            ->map(static fn (WorkoutSession $session): int => (int) $session->id)
            ->values()
            ->all();

        $sessionEntries = $this->formEntryService
            ->listFilledWithAnswersForSessions($sessionIds)
            ->groupBy(static fn (FormEntry $entry): int => (int) $entry->session_id);

        return [
            'patient_id' => (int) $patient->id,
            'case_id' => (int) $case->id,
            'patient_main' => $this->patientMain($patient),
            'subjective' => $this->subjective($patient),
            'health_profile' => $this->healthProfile($patient, $patientUserId),
            'case' => $this->caseDetails($case),
            'case_assessments_templates' => $this->exportEntries(
                $this->formEntryService->listFilledWithAnswersForCase((int) $case->id),
            ),
            'sessions' => $this->sessions($sessions, $sessionEntries),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function patientMain(Patient $patient): array
    {
        $user = $patient->user;

        return [
            'id' => (int) $patient->id,
            'user_id' => (int) $patient->user_id,
            'file_no' => $this->text($patient->file_no),
            'first_name' => $this->text($user?->first_name),
            'middle_name' => $this->text($user?->middle_name),
            'last_name' => $this->text($user?->last_name),
            'full_name' => $this->text($patient->fullName()) ?: null,
            'age' => (int) $patient->age,
            'date_of_birth' => $this->date($user?->date_of_birth),
            'gender' => $this->text($user?->gender),
            'nationality' => $this->text($user?->nationality),
            'blood_type' => $this->text($user?->blood_type),
            'phone' => $this->text($user?->phone),
            'email' => $this->text($user?->email),
            'address' => $this->text($user?->address),
            'is_clinic_patient' => (bool) $patient->is_clinic_patient,
            'is_private_patient' => (bool) $patient->is_private_patient,
            'first_visit_date' => $this->date($patient->first_visit_date),
            'referred_by' => $this->text($patient->reffered_by),
            'referred_date' => $this->date($patient->referred_date),
            'diagnosis' => $this->text($patient->diagnosis),
            'note' => $this->text($patient->note),
            'clinical_note' => $this->text($patient->clinical_note),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subjective(Patient $patient): array
    {
        return [
            'mother_name' => $this->text($patient->mother_name),
            'father_name' => $this->text($patient->father_name),
            'family_tel' => $this->text($patient->family_tel),
            'profession' => $this->text($patient->profession),
            'educational_level' => $this->text($patient->educational_level),
            'marital_status' => $this->text($patient->marital_status),
            'nb_children' => $patient->nb_children !== null ? (int) $patient->nb_children : null,
            'workplace' => $this->text($patient->workplace),
            'work_phone' => $this->text($patient->work_phone),
            'emergency_contact_name' => $this->text($patient->emergency_contact_name),
            'emergency_contact_relation' => $this->text($patient->emergency_contact_relation),
            'insurance_provider' => $this->text($patient->insurance_provider),
            'insurance_holder_name' => $this->text($patient->insurance_holder_name),
            'insurance_phone' => $this->text($patient->insurance_phone),
            'pmh' => $this->text($patient->pmh),
            'family_history' => $this->text($patient->family_history),
            'general_health_status' => $this->text($patient->general_health_status),
            'referral_medication' => $this->text($patient->referral_medication),
            'activities_personal' => $this->text($patient->activities_personal),
            'activities_work' => $this->text($patient->activities_work),
            'activities_leisure' => $this->text($patient->activities_leisure),
            'activities_devices' => $this->text($patient->activities_devices),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function healthProfile(Patient $patient, int $patientUserId): array
    {
        $history = $this->medicalHistoryService->listForPatient($patientUserId);

        return [
            'sleep_pattern' => $this->text($patient->sleep_pattern),
            'chronic_conditions' => $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->chronic_disease))
                ->values()
                ->map(fn (MedicalHistory $row): array => [
                    'id' => (int) $row->id,
                    'chronic_disease' => $this->text($row->chronic_disease),
                    'since' => $this->date($row->since),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'allergies' => $history
                ->filter(static fn (MedicalHistory $row): bool => filled($row->allergies))
                ->values()
                ->map(fn (MedicalHistory $row): array => [
                    'id' => (int) $row->id,
                    'allergies' => $this->text($row->allergies),
                    'since' => $this->date($row->since),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'previous_rehabilitation' => $this->rehabilitationService
                ->listForPatient($patientUserId)
                ->values()
                ->map(fn (PreviousRehabilation $row): array => [
                    'id' => (int) $row->id,
                    'condition' => $this->text($row->condition),
                    'treatment_type' => $this->text($row->treatment_type),
                    'duration' => $this->text($row->duration),
                    'clinic' => $this->text($row->clinic),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'surgical_history' => $this->surgicalHistoryService
                ->listForPatient($patientUserId)
                ->values()
                ->map(fn (SurgicalHistory $row): array => [
                    'id' => (int) $row->id,
                    'surgery_name' => $this->text($row->surgery_name),
                    'surgery_date' => $this->date($row->surgery_date),
                    'hospital' => $this->text($row->hospital),
                    'surgeon' => $this->text($row->surgeon),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'medications' => $this->medicationService
                ->listForPatient($patientUserId)
                ->values()
                ->map(fn (MedicationHistory $row): array => [
                    'id' => (int) $row->id,
                    'medication_name' => $this->text($row->medicationm_name),
                    'dosage' => $this->text($row->dosage),
                    'frequency' => $this->text($row->frequency),
                    'start_date' => $this->date($row->start_date),
                    'end_date' => $this->date($row->end_date),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function caseDetails(Injury $case): array
    {
        return [
            'id' => (int) $case->id,
            'title' => $this->text($case->title),
            'status' => $this->text($case->status),
            'injury_type' => $this->text($case->injury_type),
            'body_area' => $this->text($case->body_area),
            'severity' => $this->text($case->severity),
            'cause' => $this->text($case->cause),
            'injury_date' => $this->date($case->injury_date),
            'end_date' => $this->date($case->end_date),
            'diagnose' => $this->text($case->diagnose),
            'chief_complaint' => $this->text($case->chief_complaint),
            'past_medical_history' => $this->text($case->past_medical_history),
            'general_health_status' => $this->text($case->general_health_status),
            'activities_personal' => $this->text($case->activities_personal),
            'activities_work' => $this->text($case->activities_work),
            'activities_leisure' => $this->text($case->activities_leisure),
            'activities_devices' => $this->text($case->activities_devices),
            'referred_by_dr' => $this->text($case->referred_by_dr),
            'date_of_referral' => $this->date($case->date_of_referral),
            'notes' => $this->text($case->notes),
            'discharge_summary' => $this->text($case->discharge_summary),
            'lifestyle' => $case->lifestyles
                ->values()
                ->map(fn (InjuryLifestyle $row): array => [
                    'id' => (int) $row->id,
                    'physical_activities_level' => $this->text($row->physical_activities_level),
                    'work_type' => $this->text($row->work_type),
                    'sleep_quality' => $this->text($row->sleep_quality),
                    'diet_quality' => $this->text($row->diet_quality),
                    'smoking' => $this->text($row->smoking),
                    'alcohol' => $this->text($row->alcohol),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'psychological' => $case->psychologicalRecords
                ->values()
                ->map(fn (InjuryPsychological $row): array => [
                    'id' => (int) $row->id,
                    'stress_level' => $row->stress_level !== null ? (int) $row->stress_level : null,
                    'motivation_level' => $row->motivation_level !== null ? (int) $row->motivation_level : null,
                    'mental_barriers' => $this->text($row->mental_barriers),
                    'compliance_level' => $this->text($row->compliance_level),
                    'notes' => $this->text($row->notes),
                ])
                ->all(),
            'pain_points' => $case->painPoints
                ->values()
                ->map(fn (PainPoint $row): array => [
                    'id' => (int) $row->id,
                    'x' => (string) $row->x,
                    'y' => (string) $row->y,
                    'severity' => $this->text($row->severity),
                ])
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, WorkoutSession>  $sessions
     * @param  Collection<int, Collection<int, FormEntry>>  $sessionEntries
     * @return list<array<string, mixed>>
     */
    private function sessions(Collection $sessions, Collection $sessionEntries): array
    {
        return $sessions
            ->values()
            ->map(function (WorkoutSession $session, int $index) use ($sessionEntries): array {
                $entries = $sessionEntries->get((int) $session->id, collect());

                return [
                    'id' => (int) $session->id,
                    'ordinal' => $index + 1,
                    'session_date' => $this->date($session->session_date),
                    'duration_minutes' => $session->duration_minutes !== null
                        ? (int) $session->duration_minutes
                        : null,
                    'pain_level_before' => $session->pain_level_before !== null
                        ? (int) $session->pain_level_before
                        : null,
                    'pain_level_after' => $session->pain_level_after !== null
                        ? (int) $session->pain_level_after
                        : null,
                    'progression_evaluation' => $this->text($session->progression_evaluation),
                    'notes' => $this->text($session->notes),
                    'feedback' => $this->text($session->feedback),
                    'treatment' => $this->text($session->treatment),
                    'exercises' => $session->sessionExercises
                        ->values()
                        ->map(fn (SessionExercise $row): array => $this->sessionExercise($row))
                        ->all(),
                    'assessments_templates' => $this->exportEntries($entries),
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionExercise(SessionExercise $row): array
    {
        $exercise = $row->exercise;

        return [
            'id' => (int) $row->id,
            'exercise_id' => (int) $row->exercise_id,
            'name' => $this->text($exercise instanceof Exercise ? $exercise->name : null),
            'description' => $this->text($exercise instanceof Exercise ? $exercise->desc : null),
            'instructions' => $this->text($exercise instanceof Exercise ? $exercise->instructions : null),
            'target_muscle' => $this->text($exercise instanceof Exercise ? $exercise->target_munscle : null),
            'body_area' => $this->text($exercise instanceof Exercise ? $exercise->body_area : null),
            'difficulty' => $this->text($exercise instanceof Exercise ? $exercise->difficulety_klevel : null),
            'equipment_needed' => $this->text($exercise instanceof Exercise ? $exercise->equipment_needed : null),
            'sets' => $row->sets !== null ? (int) $row->sets : null,
            'reps' => $row->reps !== null ? (int) $row->reps : null,
            'weight' => $row->weight !== null ? (float) $row->weight : null,
            'duration_seconds' => $row->duration_seconds !== null ? (int) $row->duration_seconds : null,
            'session_equipment' => $this->text($row->eequipment),
            'notes' => $this->text($row->notes),
        ];
    }

    /**
     * @param  Collection<int, FormEntry>  $entries
     * @return list<array<string, mixed>>
     */
    private function exportEntries(Collection $entries): array
    {
        return $entries
            ->values()
            ->map(fn (FormEntry $entry): array => $this->formEntryService->exportFilledEntryForAgent($entry))
            ->all();
    }

    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        return null;
    }
}

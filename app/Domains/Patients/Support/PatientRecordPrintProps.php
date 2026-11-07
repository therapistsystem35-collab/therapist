<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Core\Export\ExportLogoHelper;
use App\Core\Export\PrintText;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Enums\Gender;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The patient record export data (ExportPatientRecordAction::buildViewData) as props for
 * resources/js/print/PatientRecord.tsx. A section the caller did not ask for is null; text is trimmed
 * to null when empty, dates and phone numbers are written as the record has always shown them.
 */
final class PatientRecordPrintProps
{
    public function __construct(
        private readonly PhoneDisplayFormatter $phoneFormatter,
        private readonly FormEntryService $formEntries,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function from(array $data): array
    {
        /** @var Patient $patient */
        $patient = $data['patient'];
        $user = $patient->user;
        $sections = array_fill_keys($data['sections'], true);
        $text = static fn (mixed $value): ?string => PrintText::text($value);
        $phone = fn (mixed $value): ?string => $text($this->phoneFormatter->format(is_string($value) ? $value : null));
        $auth = auth()->user();
        $generatedBy = trim((string) ($data['generatedBy'] ?? '')) !== ''
            ? (string) $data['generatedBy']
            : (trim(($auth?->first_name ?? '').' '.($auth?->last_name ?? '')) ?: ($auth?->email ?? '—'));

        return [
            'logo' => ExportLogoHelper::logoDataUri(),
            'generatedAt' => now()->format('M d, Y'),
            'generatedBy' => $generatedBy,
            'footerGeneratedAt' => now()->format('M d, Y \a\t H:i'),
            'patient' => [
                'name' => trim(implode(' ', array_filter([$user?->first_name, $user?->middle_name, $user?->last_name]))),
                'fileNo' => $text($patient->file_no),
                'age' => $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->age : null,
                'gender' => Gender::tryFromLoose($user?->gender)?->value,
                'phone' => $phone($user?->phone),
                'bloodType' => $text($user?->blood_type),
            ],
            'truncated' => collect($data['truncation'] ?? [])->contains(true),
            'personal' => isset($sections['personal_info']) ? [
                'nationality' => $text(NationalityPreset::displayFor($user?->nationality)),
                'profession' => $text($patient->profession),
                'maritalStatus' => $patient->marital_status ? ucfirst((string) $patient->marital_status) : null,
                'education' => $text($patient->educational_level),
                'firstVisit' => PrintText::date($patient->first_visit_date),
                'email' => $text($user?->email),
                'dateOfBirth' => PrintText::date($user?->date_of_birth),
                'familyTel' => $phone($patient->family_tel),
                'mother' => $text($patient->mother_name),
                'father' => $text($patient->father_name),
                'children' => $patient->nb_children !== null ? (string) $patient->nb_children : null,
                'address' => $text($user?->address),
                'emergencyName' => $text($patient->emergency_contact_name),
                'emergencyRelation' => $text($patient->emergency_contact_relation),
                'workplace' => $text($patient->workplace),
                'workPhone' => $phone($patient->work_phone),
                'insuranceProvider' => $text($patient->insurance_provider),
                'insuranceHolder' => $text($patient->insurance_holder_name),
                'insurancePhone' => $phone($patient->insurance_phone),
                'bloodType' => $text($user?->blood_type),
            ] : null,
            'referral' => isset($sections['referral']) ? [
                'diagnosis' => $text($patient->diagnosis),
                'familyHistory' => $text($patient->family_history),
                'referredBy' => $text($patient->reffered_by),
                'referredDate' => PrintText::date($patient->referred_date),
                'complaint' => $text($patient->note),
                'medicalHistory' => $text($patient->pmh),
                'healthStatus' => $text($patient->general_health_status),
            ] : null,
            'medications' => isset($sections['medications']) ? $data['medications']->map(static fn ($med): array => [
                'name' => $text($med->medicationm_name),
                'dosage' => $text($med->dosage),
                'frequency' => $text($med->frequency),
                'start' => PrintText::date($med->start_date),
                'end' => PrintText::date($med->end_date),
            ])->values()->all() : null,
            'medicalHistory' => isset($sections['medical_history']) ? $data['medicalHistory']->map(static fn ($row): array => [
                'type' => filled($row->chronic_disease) ? 'condition' : (filled($row->allergies) ? 'allergy' : null),
                'name' => $text($row->chronic_disease ?: $row->allergies),
                'since' => $row->since?->format('d M Y'),
                'notes' => $text($row->notes),
            ])->values()->all() : null,
            'surgicalHistory' => isset($sections['surgical_history']) ? $data['surgicalHistory']->map(static fn ($row): array => [
                'name' => $text($row->surgery_name),
                'date' => PrintText::date($row->surgery_date),
                'hospital' => $text($row->hospital),
                'surgeon' => $text($row->surgeon),
                'notes' => $text($row->notes),
            ])->values()->all() : null,
            'rehabilitation' => isset($sections['rehabilitation']) ? $data['rehabilitation']->map(static fn ($row): array => [
                'condition' => $text($row->condition),
                'treatment' => $text($row->treatment_type),
                'duration' => $text($row->duration),
                'clinic' => $text($row->clinic),
                'notes' => $text($row->notes),
            ])->values()->all() : null,
            'cases' => isset($sections['cases']) ? $data['cases']->map(fn ($case): array => $this->case($case))->values()->all() : null,
            'notes' => isset($sections['notes']) ? [
                'profile' => $patient->note ? [
                    'date' => $patient->updated_at ? Carbon::parse($patient->updated_at)->format('M d, Y') : '',
                    'text' => (string) $patient->note,
                ] : null,
                'forms' => $this->forms($data['formEntries']),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function case(mixed $case): array
    {
        $text = static fn (mixed $value): ?string => PrintText::text($value);
        $physical = PhysicalExamSystemTemplates::summarize($case->formEntries);
        $sessions = $case->workoutSessions->sortBy('session_date')->values();

        return [
            'title' => $text($case->title),
            'status' => ucfirst(str_replace('_', ' ', (string) $case->status)),
            'statusTone' => match ($case->status) {
                'active' => 'success',
                'on_hold' => 'warning',
                default => 'neutral',
            },
            'bodyArea' => $text($case->body_area),
            'severity' => CaseSeverity::tryFromLoose($case->severity)?->label(),
            'start' => PrintText::date($case->injury_date),
            'closed' => PrintText::date($case->end_date),
            'type' => $text($case->injury_type),
            'cause' => $text($case->cause),
            'diagnosis' => $text($case->diagnose),
            'activities' => [
                'personal' => $text($case->activities_personal),
                'work' => $text($case->activities_work),
                'devices' => $text($case->activities_devices),
            ],
            'notes' => $text($case->notes),
            'sessions' => $sessions->map(static fn ($session): array => [
                'date' => PrintText::date($session->session_date),
                'durationMinutes' => $session->duration_minutes ? (int) $session->duration_minutes : null,
                'progression' => $text($session->progression_evaluation),
                'notes' => $text($session->notes !== null ? Str::limit($session->notes, 120) : null),
                'exercises' => $session->sessionExercises->map(static fn ($row): array => [
                    'name' => $text($row->exercise?->name),
                    'sets' => $row->sets !== null ? (string) $row->sets : null,
                    'reps' => $row->reps !== null ? (string) $row->reps : null,
                    'notes' => $text($row->notes),
                ])->values()->all(),
            ])->all(),
            'physical' => $physical['has_any_data'] ? [
                'painLevel' => isset($physical['pain_level']) ? $text($physical['pain_level']) : null,
                'inspection' => $text($physical['inspection'] ?? null),
                'palpation' => $text($physical['palpation'] ?? null),
                'romRecorded' => (bool) ($physical['rom_strength_recorded'] ?? false),
                'medications' => $text($physical['medications_for_problem'] ?? null),
                'functionalLimits' => $text($physical['functional_limitations'] ?? null),
                'sensory' => $text($physical['sensory_motor_reflexes'] ?? null),
                'ergoGait' => $text($physical['ergo_gait'] ?? null),
            ] : null,
            'lifestyle' => $case->lifestyles->map(static fn ($row): array => [
                'activity' => $text($row->physical_activities_level),
                'work' => $text($row->work_type),
                'sleep' => $text($row->sleep_quality),
                'diet' => $text($row->diet_quality),
                'smoking' => $text($row->smoking),
                'alcohol' => $text($row->alcohol),
                'notes' => $text($row->notes),
            ])->values()->all(),
            'psychological' => $case->psychologicalRecords->map(static fn ($row): array => [
                'stress' => $row->stress_level !== null ? (string) $row->stress_level : null,
                'motivation' => $row->motivation_level !== null ? (string) $row->motivation_level : null,
                'barriers' => $text($row->mental_barriers),
                'compliance' => $text($row->compliance_level),
                'notes' => $text($row->notes),
            ])->values()->all(),
            'documents' => $case->documents->map(static fn ($doc): array => [
                'fileName' => $text($doc->file_name),
                'category' => $text($doc->category),
                'fileType' => $text($doc->file_type),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $entries
     * @return list<array<string, mixed>>
     */
    private function forms(Collection $entries): array
    {
        return $entries->map(fn ($entry): array => [
            'template' => PrintText::text($entry->template?->name),
            'filledAt' => PrintText::date($entry->filled_at),
            'case' => $entry->injury ? ($entry->injury->title ?? 'Case #'.$entry->injury_id) : null,
            'session' => $entry->session ? ($entry->session->session_date?->format('M d, Y') ?? '') : null,
            'answers' => $entry->answers->map(fn ($answer): array => [
                'label' => PrintText::text($answer->templateField?->label),
                'value' => $answer->templateField !== null
                    ? $this->formEntries->displayValue($answer->templateField, (string) $answer->value)
                    : ((string) $answer->value !== '' ? (string) $answer->value : '—'),
            ])->values()->all(),
        ])->values()->all();
    }
}

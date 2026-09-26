<?php

declare(strict_types=1);

use App\Core\AgenticAi\Actions\LoadCaseAgentContextAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;

function loadCaseAgentContext(
    int $patientId,
    int $caseId,
    int $therapistUserId,
): array {
    return app(LoadCaseAgentContextAction::class)->execute(new LoadCaseAgentContextData(
        patientId: $patientId,
        caseId: $caseId,
        actingTherapistId: $therapistUserId,
    ));
}

it('assembles the full case payload from patient id and case id and skips documents', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $patient = makePatient($therapistUserId);
    $patient->user->forceFill([
        'first_name' => 'Lina',
        'last_name' => 'Haddad',
        'date_of_birth' => '1979-03-12',
        'gender' => 'female',
        'nationality' => 'LB',
        'blood_type' => 'A+',
    ])->save();
    $patient->forceFill([
        'file_no' => 'P-8891',
        'profession' => 'teacher',
        'workplace' => 'primary school',
        'pmh' => 'hypothyroidism',
        'sleep_pattern' => 'wakes 2–3 times',
        'activities_work' => 'standing 6 hours',
        'diagnosis' => 'old note',
        'clinical_note' => 'prefers morning sessions',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Right knee pain',
        'body_area' => 'Knee',
        'severity' => 'moderate',
        'diagnose' => 'suspected PFPS',
        'chief_complaint' => 'Pain on stairs',
        'notes' => 'No locking',
    ]);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'hypothyroidism',
        'since' => '2018-01-01',
        'notes' => 'stable',
    ]);
    MedicalHistory::factory()->allergy()->create([
        'user_id' => $patient->user_id,
        'allergies' => 'penicillin',
        'since' => '2010-06-01',
        'notes' => null,
    ]);
    MedicationHistory::factory()->create([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'levothyroxine',
        'dosage' => '75mcg',
        'frequency' => 'Once daily',
        'start_date' => '2018-02-01',
        'end_date' => null,
    ]);
    SurgicalHistory::factory()->create([
        'user_id' => $patient->user_id,
        'surgery_name' => 'appendectomy',
        'surgery_date' => '2005-04-01',
        'hospital' => 'RHUH',
        'surgeon' => 'Dr. Nassar',
        'notes' => null,
    ]);
    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'ankle sprain',
        'treatment_type' => 'Physiotherapy',
        'duration' => '6 weeks',
        'clinic' => 'City PT',
        'notes' => null,
    ]);

    InjuryLifestyle::query()->create([
        'injury_id' => $case->id,
        'physical_activities_level' => 'moderate',
        'work_type' => 'standing',
        'sleep_quality' => 'poor',
        'diet_quality' => 'fair',
        'smoking' => 'no',
        'alcohol' => 'rarely',
        'notes' => 'walks to school',
    ]);
    InjuryPsychological::query()->create([
        'injury_id' => $case->id,
        'stress_level' => 6,
        'motivation_level' => 8,
        'mental_barriers' => 'fear of stairs',
        'compliance_level' => 'good',
        'notes' => null,
    ]);
    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.4123,
        'y' => 0.5500,
        'severity' => 'moderate',
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUserId,
        'session_date' => '2026-09-01',
        'duration_minutes' => 45,
        'pain_level_before' => 7,
        'pain_level_after' => 4,
        'progression_evaluation' => 'better stairs',
        'notes' => 'tolerated well',
        'feedback' => 'less morning stiffness',
        'treatment' => 'quad set + taping',
    ]);
    $exercise = Exercise::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Terminal knee extension',
        'desc' => 'Banded TKE',
        'instructions' => 'Slow 3 seconds out',
        'target_munscle' => 'quadriceps',
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'band',
        'is_active' => true,
        'is_default' => false,
    ]);
    SessionExercise::factory()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => 3,
        'reps' => 12,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => 'Resistance band',
        'notes' => 'no pain at 12',
    ]);

    $caseTemplate = Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Knee intake',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    $caseField = TemplateField::query()->create([
        'template_id' => $caseTemplate->id,
        'label' => 'Special tests',
        'field_key' => 'special_tests',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);
    $formEntries = app(FormEntryService::class);
    $filledCaseEntry = $formEntries->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $caseTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $formEntries->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $filledCaseEntry->id,
        templateFieldId: (int) $caseField->id,
        value: 'Painful step-down',
        therapistUserId: $therapistUserId,
    ));
    $formEntries->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $caseTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));

    $sessionTemplate = Template::query()->create([
        'user_id' => $therapistUserId,
        'name' => 'Session SOAP',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => true,
    ]);
    $sessionField = TemplateField::query()->create([
        'template_id' => $sessionTemplate->id,
        'label' => 'Objective',
        'field_key' => 'objective',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);
    $filledSessionEntry = $formEntries->assignToSession(new AssignTemplateToSessionData(
        templateId: (int) $sessionTemplate->id,
        sessionId: (int) $session->id,
        therapistUserId: $therapistUserId,
    ));
    $formEntries->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $filledSessionEntry->id,
        templateFieldId: (int) $sessionField->id,
        value: 'Full ROM',
        therapistUserId: $therapistUserId,
    ));

    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapistUserId,
        'file_path' => 'patients/secret.pdf',
        'file_name' => 'secret.pdf',
        'file_type' => 'pdf',
    ]);
    InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $therapistUserId,
        'file_path' => 'injuries/xray.pdf',
        'file_name' => 'xray.pdf',
        'file_type' => 'pdf',
    ]);
    SessionDocument::query()->create([
        'session_id' => $session->id,
        'uploaded_by' => $therapistUserId,
        'file_url' => 'sessions/photo.jpg',
        'file_type' => 'jpg',
    ]);

    $payload = loadCaseAgentContext((int) $patient->id, (int) $case->id, $therapistUserId);

    expect($payload['patient_id'])->toBe((int) $patient->id)
        ->and($payload['case_id'])->toBe((int) $case->id)
        ->and($payload['patient_main']['file_no'])->toBe('P-8891')
        ->and($payload['patient_main']['first_name'])->toBe('Lina')
        ->and($payload['patient_main']['clinical_note'])->toBe('prefers morning sessions')
        ->and($payload['subjective']['profession'])->toBe('teacher')
        ->and($payload['subjective']['pmh'])->toBe('hypothyroidism')
        ->and($payload['health_profile']['sleep_pattern'])->toBe('wakes 2–3 times')
        ->and($payload['health_profile']['chronic_conditions'][0]['chronic_disease'])->toBe('hypothyroidism')
        ->and($payload['health_profile']['allergies'][0]['allergies'])->toBe('penicillin')
        ->and($payload['health_profile']['medications'][0]['medication_name'])->toBe('levothyroxine')
        ->and($payload['health_profile']['surgical_history'][0]['surgery_name'])->toBe('appendectomy')
        ->and($payload['health_profile']['previous_rehabilitation'][0]['condition'])->toBe('ankle sprain')
        ->and($payload['case']['title'])->toBe('Right knee pain')
        ->and($payload['case']['diagnose'])->toBe('suspected PFPS')
        ->and($payload['case']['lifestyle'][0]['work_type'])->toBe('standing')
        ->and($payload['case']['psychological'][0]['mental_barriers'])->toBe('fear of stairs')
        ->and($payload['case']['pain_points'][0]['severity'])->toBe('moderate')
        ->and($payload['case_assessments_templates'])->toHaveCount(1)
        ->and($payload['case_assessments_templates'][0]['answers'][0]['value'])->toBe('Painful step-down')
        ->and($payload['sessions'])->toHaveCount(1)
        ->and($payload['sessions'][0]['treatment'])->toBe('quad set + taping')
        ->and($payload['sessions'][0]['notes'])->toBe('tolerated well')
        ->and($payload['sessions'][0]['exercises'][0]['name'])->toBe('Terminal knee extension')
        ->and($payload['sessions'][0]['exercises'][0])->not->toHaveKey('description')
        ->and($payload['sessions'][0]['exercises'][0])->not->toHaveKey('instructions')
        ->and($payload['sessions'][0]['exercises'][0]['sets'])->toBe(3)
        ->and($payload['sessions'][0]['assessments_templates'][0]['answers'][0]['value'])->toBe('Full ROM')
        ->and($payload)->not->toHaveKey('documents')
        ->and($payload['patient_main'])->not->toHaveKey('documents')
        ->and($payload['health_profile'])->not->toHaveKey('documents')
        ->and($payload['case'])->not->toHaveKey('documents')
        ->and($payload['sessions'][0])->not->toHaveKey('documents')
        ->and(json_encode($payload))->not->toContain('secret.pdf')
        ->and(json_encode($payload))->not->toContain('xray.pdf')
        ->and(json_encode($payload))->not->toContain('photo.jpg')
        ->and(json_encode($payload))->not->toContain('Banded TKE')
        ->and(json_encode($payload))->not->toContain('Slow 3 seconds out');
});

it('keeps only the newest sessions for the agent payload', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $patient = makePatient($therapistUserId);
    $case = Injury::factory()->forPatient($patient)->create();

    foreach (range(1, 21) as $day) {
        WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $therapistUserId,
            'session_date' => sprintf('2026-01-%02d', $day),
            'notes' => $day === 1 ? 'oldest-session-note' : 'session-'.$day,
        ]);
    }

    $payload = loadCaseAgentContext((int) $patient->id, (int) $case->id, $therapistUserId);

    expect($payload['sessions'])->toHaveCount(20)
        ->and(collect($payload['sessions'])->pluck('notes')->all())->not->toContain('oldest-session-note')
        ->and($payload['sessions'][0]['session_date'])->toBe('2026-01-02')
        ->and($payload['sessions'][19]['session_date'])->toBe('2026-01-21');
});

it('rejects a case that does not belong to the acting therapist', function (): void {
    $owner = makeTherapistProfile();
    $other = makeTherapistProfile();
    $patient = makePatient((int) $owner->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    loadCaseAgentContext((int) $patient->id, (int) $case->id, (int) $other->user_id);
})->throws(CaseAgentBriefCannotGenerateException::class, 'The case brief could not load this case.');

it('rejects a case that does not belong to the patient', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $otherPatient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($otherPatient)->create();

    loadCaseAgentContext((int) $patient->id, (int) $case->id, (int) $therapist->user_id);
})->throws(CaseAgentBriefCannotGenerateException::class, 'The case brief could not load this case.');

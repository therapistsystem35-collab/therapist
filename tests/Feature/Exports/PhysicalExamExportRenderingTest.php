<?php

declare(strict_types=1);

use App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction;
use App\Core\Export\ArabicTextShaper;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Actions\AssignTemplateToCaseAction;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Database\Seeders\PhysicalExamTemplateSeeder;

function fillSeededPhysicalExamTemplatesForCase(Injury $case, int $therapistUserId): void
{
    $romTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::ROM_STRENGTH_NAME)->firstOrFail();
    $painTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)->firstOrFail();
    $inspectionTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME)->firstOrFail();

    $romEntry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $romTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $romField = TemplateField::query()->where('template_id', $romTemplate->id)->where('field_key', 'range_of_motion')->firstOrFail();
    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $romEntry->id,
        templateFieldId: (int) $romField->id,
        value: json_encode(['neck' => ['left' => '90', 'right' => '85']], JSON_THROW_ON_ERROR),
        therapistUserId: $therapistUserId,
    ));

    $painEntry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $painTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $painLevelField = TemplateField::query()->where('template_id', $painTemplate->id)->where('field_key', 'pain_level')->firstOrFail();
    $medicationsField = TemplateField::query()->where('template_id', $painTemplate->id)->where('field_key', 'medications_for_problem')->firstOrFail();
    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $painEntry->id,
        templateFieldId: (int) $painLevelField->id,
        value: '6',
        therapistUserId: $therapistUserId,
    ));
    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $painEntry->id,
        templateFieldId: (int) $medicationsField->id,
        value: 'Ibuprofen PRN',
        therapistUserId: $therapistUserId,
    ));

    $inspectionEntry = app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
        templateId: (int) $inspectionTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $inspectionField = TemplateField::query()->where('template_id', $inspectionTemplate->id)->where('field_key', 'inspection')->firstOrFail();
    app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
        formEntryId: (int) $inspectionEntry->id,
        templateFieldId: (int) $inspectionField->id,
        value: 'Visible swelling over lateral malleolus',
        therapistUserId: $therapistUserId,
    ));
}

it('renders the case detail sections only in the case report export', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $patient->user->forceFill([
        'first_name' => 'Sarah',
        'middle_name' => 'علي',
        'last_name' => 'Demo',
    ])->save();
    $patient->load('user');

    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'title' => 'Lower Back Rehabilitation',
        'body_area' => 'Lower back',
        'severity' => 'moderate',
        'injury_type' => 'Chronic',
        'cause' => 'Desk work',
        'diagnose' => 'Lumbar strain',
        'notes' => 'Core weakness',
        'discharge_summary' => null,
        'injury_date' => Carbon\Carbon::parse('2026-07-01'),
    ]);
    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => Carbon\Carbon::parse('2026-07-10'),
        'duration_minutes' => 45,
        'pain_level_before' => 7,
        'pain_level_after' => 4,
        'progression_evaluation' => 'Improving',
        'notes' => 'Tolerated well',
    ]);

    fillSeededPhysicalExamTemplatesForCase($case, (int) $therapist->user_id);

    app(ExportCaseReportAction::class)->execute($patient, $case, ['cases']);
    $case->load([
        'workoutSessions',
        'formEntries.template',
        'formEntries.answers.templateField',
        'therapist',
    ]);

    $html = view('exports.case-report', [
        'patient' => $patient,
        'case' => $case,
        'therapist' => $case->therapist,
        'sessions' => $case->workoutSessions,
        'sections' => ['cases'],
        'logoDataUri' => null,
    ])->render();

    expect($html)->toContain("font-family: 'Amiri'")
        ->and($html)->toContain(ArabicTextShaper::renderMixedAware('Sarah علي Demo'))
        ->and($html)->toContain('Lower Back Rehabilitation')
        ->and($html)->toContain('Active')
        ->and($html)->toContain('Timeline:')
        ->and($html)->toContain('Case info')
        ->and($html)->toContain('Lower back')
        ->and($html)->toContain('Moderate')
        ->and($html)->toContain('Chronic')
        ->and($html)->toContain('Desk work')
        ->and($html)->toContain('Lumbar strain')
        ->and($html)->toContain('Core weakness')
        ->and($html)->toContain('<div class="field-label">Discharge Summary</div>')
        ->and($html)->toContain('Sessions')
        ->and($html)->toContain('7 → 4')
        ->and($html)->toContain('Improving')
        ->and($html)->toContain('Assigned templates')
        ->and($html)->toContain('Last filled')
        ->not->toContain('Personal information')
        ->not->toContain('Referral &amp; diagnosis')
        ->not->toContain('Physical assessment')
        ->not->toContain('Lifestyle')
        ->not->toContain('Psychological')
        ->not->toContain('Pain map')
        ->not->toContain('Position (from left)')
        ->not->toContain('Position (from top)')
        ->not->toContain('Case notes')
        ->not->toContain('Visible swelling over lateral malleolus')
        ->not->toContain('Ibuprofen PRN')
        ->not->toContain('ROM &amp; strength recorded');
});

it('renders seeded physical exam template data in the therapist bulk export case report', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $case->setRelation('patient', $patient);

    fillSeededPhysicalExamTemplatesForCase($case, (int) $therapist->user_id);

    app(RenderTherapistExportCaseReportAction::class)->execute($case, 'Demo Therapist');

    $html = view('exports.therapist-export-case-report', [
        'patient' => $case->patient,
        'case' => $case,
        'generatedBy' => 'Demo Therapist',
        'logoDataUri' => null,
    ])->render();

    expect($html)->toContain('<td>6</td>')
        ->and($html)->toContain('Visible swelling over lateral malleolus')
        ->and($html)->toContain('Ibuprofen PRN');
});

it('renders seeded physical exam template data in the patient record export', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    fillSeededPhysicalExamTemplatesForCase($case, (int) $therapist->user_id);

    app(ExportPatientRecordAction::class)->execute($patient, ['cases'], 'Demo Therapist');

    $html = view('exports.patient-record', [
        'patient' => $patient,
        'sections' => ['cases'],
        'medications' => collect(),
        'medicalHistory' => collect(),
        'surgicalHistory' => collect(),
        'rehabilitation' => collect(),
        'cases' => $patient->injuries,
        'formEntries' => collect(),
        'logoDataUri' => null,
        'generatedBy' => 'Demo Therapist',
    ])->render();

    expect($html)->toContain('Visible swelling over lateral malleolus')
        ->and($html)->toContain('Ibuprofen PRN')
        ->and($html)->toContain('ROM &amp; strength recorded')
        ->and($html)->toContain('>6<');
});

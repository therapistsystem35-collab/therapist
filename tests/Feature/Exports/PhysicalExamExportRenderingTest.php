<?php

declare(strict_types=1);

use App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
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

it('renders seeded physical exam template data in the case report export', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    fillSeededPhysicalExamTemplatesForCase($case, (int) $therapist->user_id);

    app(ExportCaseReportAction::class)->execute($patient, $case, ['cases']);

    $html = view('exports.case-report', [
        'patient' => $patient,
        'case' => $case,
        'sessions' => $case->workoutSessions,
        'sections' => ['cases'],
        'logoDataUri' => null,
    ])->render();

    expect($html)->toContain('<td>6</td>')
        ->and($html)->toContain('Visible swelling over lateral malleolus')
        ->and($html)->toContain('Ibuprofen PRN')
        ->and($html)->toContain('ROM &amp; strength recorded');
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

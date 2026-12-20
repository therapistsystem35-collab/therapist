<?php

declare(strict_types=1);

use App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Database\Seeders\PhysicalExamTemplateSeeder;

require_once __DIR__.'/Support/PdfContractCases.php';

function fillSeededPhysicalExamTemplatesForCase(Injury $case, int $therapistUserId): void
{
    $romTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::ROM_NAME)->firstOrFail();
    $painTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)->firstOrFail();
    $inspectionTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME)->firstOrFail();

    $romEntry = app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $romTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $romField = TemplateField::query()->where('template_id', $romTemplate->id)->where('field_key', 'range_of_motion')->firstOrFail();
    app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $romEntry->id,
        templateFieldId: (int) $romField->id,
        value: json_encode(['neck' => ['left' => '90', 'right' => '85']], JSON_THROW_ON_ERROR),
        therapistUserId: $therapistUserId,
    ));

    $painEntry = app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $painTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $painLevelField = TemplateField::query()->where('template_id', $painTemplate->id)->where('field_key', 'pain_level')->firstOrFail();
    $medicationsField = TemplateField::query()->where('template_id', $painTemplate->id)->where('field_key', 'medications_for_problem')->firstOrFail();
    app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $painEntry->id,
        templateFieldId: (int) $painLevelField->id,
        value: '6',
        therapistUserId: $therapistUserId,
    ));
    app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
        formEntryId: (int) $painEntry->id,
        templateFieldId: (int) $medicationsField->id,
        value: 'Ibuprofen PRN',
        therapistUserId: $therapistUserId,
    ));

    $inspectionEntry = app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $inspectionTemplate->id,
        injuryId: (int) $case->id,
        therapistUserId: $therapistUserId,
    ));
    $inspectionField = TemplateField::query()->where('template_id', $inspectionTemplate->id)->where('field_key', 'inspection')->firstOrFail();
    app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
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
    $render = pdfLastRender();
    $props = $render['props'];

    // The labels ("Case info", "Timeline:", "Moderate", "7 → 4" …) are written by resources/js/print/CaseReport.tsx
    // (print-case-report.test.ts); the Arabic name prints as typed, shaped by Chromium.
    expect($render['template'])->toBe('case-report')
        ->and($props['patient']['name'])->toBe('Sarah علي Demo')
        ->and($props['case'])->toMatchArray(['title' => 'Lower Back Rehabilitation', 'status' => 'Active', 'start' => 'Jul 01, 2026', 'end' => null])
        ->and($props['info'])->toMatchArray([
            'bodyArea' => 'Lower back',
            'severity' => 'moderate',
            'type' => 'Chronic',
            'cause' => 'Desk work',
            'diagnosis' => 'Lumbar strain',
            'notes' => 'Core weakness',
            'discharge' => null,
        ])
        ->and($props['sessions'][0])->toMatchArray(['painBefore' => 7, 'painAfter' => 4, 'progression' => 'Improving'])
        ->and($props['templates'])->not->toBeEmpty();

    // The physical exam answers stay out of the case report.
    $sent = json_encode($props, JSON_UNESCAPED_UNICODE);
    expect($sent)->not->toContain('Visible swelling over lateral malleolus')
        ->not->toContain('Ibuprofen PRN')
        ->not->toContain('ROM & strength recorded');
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
    // The action's contract: the caller eager loads these, as GenerateTherapistExportAction does.
    $case->load(['formEntries.template', 'formEntries.answers.templateField']);

    app(RenderTherapistExportCaseReportAction::class)->execute($case, 'Demo Therapist');
    $render = pdfLastRender();

    // The physical assessment table itself: print-therapist-export-case-report.test.ts.
    expect($render['template'])->toBe('therapist-export-case-report')
        ->and($render['props']['generatedBy'])->toBe('Demo Therapist')
        ->and($render['props']['physical'])->toMatchArray([
            'painLevel' => '6',
            'inspection' => 'Visible swelling over lateral malleolus',
            'medications' => 'Ibuprofen PRN',
        ]);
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
    $render = pdfLastRender();

    // The physical examination rows themselves: print-patient-record.test.ts.
    expect($render['template'])->toBe('patient-record')
        ->and($render['props']['cases'][0]['physical'])->toMatchArray([
            'painLevel' => '6',
            'inspection' => 'Visible swelling over lateral malleolus',
            'medications' => 'Ibuprofen PRN',
            'romRecorded' => true,
        ]);
});

<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefDocumentRouter;
use App\Core\AgenticAi\Services\CaseAgentBriefTypeSafeQuestions;
use Illuminate\Support\Facades\Http;

it('always includes always-on docs and optional tools above threshold', function (): void {
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Http::response(caseAgentTypeSafeBody(caseAgentBriefRouteAnswers(true))),
    ]);

    $names = app(CaseAgentBriefDocumentRouter::class)->route([
        'patient_id' => 1,
        'case_id' => 2,
        'patient_main' => ['diagnosis' => 'Knee pain'],
        'case' => ['body_area' => 'Knee', 'title' => 'Right knee'],
        'subjective' => [],
        'health_profile' => [],
        'sessions' => [],
        'case_assessments_templates' => [],
    ]);

    expect($names)->toContain('get_doc_07_red_flags_and_precautions_general')
        ->and($names)->toContain('get_doc_10_assessment_reasoning')
        ->and($names)->toContain('get_doc_12_ai_rules')
        ->and($names)->toContain('get_doc_12_clinical_rules')
        ->and($names)->toContain('get_doc_01_conditions_general')
        ->and(count($names))->toBeLessThanOrEqual(6);
});

it('reads always-on names from agentic config', function (): void {
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');
    config()->set('agentic.documents.tools', [
        [
            'name' => 'get_doc_07_red_flags_and_precautions_general',
            'path' => 'physio-knowledge/07_red_flags_and_precautions/general.md',
            'always' => true,
        ],
        [
            'name' => 'get_doc_01_conditions_general',
            'path' => 'physio-knowledge/01_conditions/general.md',
            'always' => false,
        ],
    ]);

    Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Http::response(caseAgentTypeSafeBody(caseAgentBriefRouteAnswers(false))),
    ]);

    $names = app(CaseAgentBriefDocumentRouter::class)->route([
        'patient_id' => 1,
        'case_id' => 2,
        'patient_main' => [],
        'case' => [],
        'subjective' => [],
        'health_profile' => [],
        'sessions' => [],
        'case_assessments_templates' => [],
    ]);

    expect($names)->toBe(['get_doc_07_red_flags_and_precautions_general']);
});

it('caps optional docs so total stays at six', function (): void {
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    $answers = caseAgentBriefRouteAnswers(false);

    foreach (array_keys(CaseAgentBriefTypeSafeQuestions::optionalToolCriteria()) as $name) {
        $answers['need_'.$name] = ['type' => 'noul', 'noul' => 0.95];
    }

    Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Http::response(caseAgentTypeSafeBody($answers)),
    ]);

    $names = app(CaseAgentBriefDocumentRouter::class)->route([
        'patient_id' => 1,
        'case_id' => 2,
        'patient_main' => [],
        'case' => [],
        'subjective' => [],
        'health_profile' => [],
        'sessions' => [],
        'case_assessments_templates' => [],
    ]);

    expect($names)->toHaveCount(6);
});

<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefSectionRecovery;
use Illuminate\Support\Facades\Http;

it('recovers canonical cards when regex only yields a Brief fallback', function (): void {
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    $markdown = "Do now safety routine\n\nPicture knee overload\n\nPlan keep walking";

    Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Http::response(caseAgentTypeSafeBody([
            'slot_B000' => ['type' => 'choice', 'choice' => 'en_do_now', 'confidence' => 0.9, 'probabilities' => []],
            'slot_B001' => ['type' => 'choice', 'choice' => 'en_picture', 'confidence' => 0.9, 'probabilities' => []],
            'slot_B002' => ['type' => 'choice', 'choice' => 'en_plan', 'confidence' => 0.9, 'probabilities' => []],
        ])),
    ]);

    $recovery = app(CaseAgentBriefSectionRecovery::class);
    $regex = app(App\Core\AgenticAi\Services\CaseAgentBriefParser::class)->localizedSections($markdown);

    expect($recovery->needsRecovery($regex, $markdown))->toBeTrue();

    $sections = $recovery->recover($markdown);

    expect($sections['en'])->toHaveCount(3)
        ->and($sections['en'][0]['heading'])->toBe('Do now')
        ->and($sections['en'][1]['heading'])->toBe('Picture')
        ->and($sections['en'][2]['heading'])->toBe('Plan');
});

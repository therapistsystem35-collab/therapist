<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefParser;
use App\Core\AgenticAi\Services\CaseAgentBriefSectionRecovery;

it('recovers canonical cards when regex only yields a Brief fallback', function (): void {
    $markdown = "Do now safety routine\n\nPicture knee overload\n\nPlan keep walking";

    $recovery = app(CaseAgentBriefSectionRecovery::class);
    $regex = app(CaseAgentBriefParser::class)->localizedSections($markdown);

    expect($recovery->needsRecovery($regex, $markdown))->toBeTrue();

    $sections = $recovery->recover($markdown);

    expect($sections['en'])->toHaveCount(3)
        ->and($sections['en'][0]['heading'])->toBe('Do now')
        ->and($sections['en'][1]['heading'])->toBe('Picture')
        ->and($sections['en'][2]['heading'])->toBe('Plan');
});

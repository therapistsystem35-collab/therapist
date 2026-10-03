<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefParser;
use App\Core\AgenticAi\Services\CaseAgentBriefQualityGate;

it('passes a bilingual five-card clinic card', function (): void {
    $markdown = caseAgentBriefDefaultMarkdown();
    $sections = app(CaseAgentBriefParser::class)->localizedSections($markdown);

    expect(app(CaseAgentBriefQualityGate::class)->passes($markdown, $sections))->toBeTrue();
});

it('fails on empty markdown', function (): void {
    expect(app(CaseAgentBriefQualityGate::class)->passes('', [
        'en' => [['heading' => 'Do now', 'body' => 'x']],
        'ar' => [['heading' => 'افعل الآن', 'body' => 'x']],
    ]))->toBeFalse();
});

it('fails when a locale is missing', function (): void {
    $sections = [
        'en' => [
            ['heading' => 'Do now', 'body' => 'a'],
            ['heading' => 'Picture', 'body' => 'b'],
            ['heading' => 'Plan', 'body' => 'c'],
            ['heading' => 'Gaps', 'body' => 'd'],
            ['heading' => 'Call', 'body' => 'e'],
        ],
        'ar' => [],
    ];

    expect(app(CaseAgentBriefQualityGate::class)->passes('## EN', $sections))->toBeFalse();
});

it('fails when a required card is missing', function (): void {
    $sections = [
        'en' => [
            ['heading' => 'Do now', 'body' => 'a'],
            ['heading' => 'Picture', 'body' => 'b'],
            ['heading' => 'Plan', 'body' => 'c'],
            ['heading' => 'Gaps', 'body' => 'd'],
        ],
        'ar' => [
            ['heading' => 'افعل الآن', 'body' => 'a'],
            ['heading' => 'الصورة', 'body' => 'b'],
            ['heading' => 'الخطة', 'body' => 'c'],
            ['heading' => 'النواقص', 'body' => 'd'],
            ['heading' => 'القرار', 'body' => 'e'],
        ],
    ];

    expect(app(CaseAgentBriefQualityGate::class)->passes('partial', $sections))->toBeFalse();
});

it('fails when a Say card slips through', function (): void {
    $sections = [
        'en' => [
            ['heading' => 'Do now', 'body' => 'a'],
            ['heading' => 'Picture', 'body' => 'b'],
            ['heading' => 'Plan', 'body' => 'c'],
            ['heading' => 'Gaps', 'body' => 'd'],
            ['heading' => 'Call', 'body' => 'e'],
            ['heading' => 'Say', 'body' => 'script'],
        ],
        'ar' => [
            ['heading' => 'افعل الآن', 'body' => 'a'],
            ['heading' => 'الصورة', 'body' => 'b'],
            ['heading' => 'الخطة', 'body' => 'c'],
            ['heading' => 'النواقص', 'body' => 'd'],
            ['heading' => 'القرار', 'body' => 'e'],
        ],
    ];

    expect(app(CaseAgentBriefQualityGate::class)->passes('with say', $sections))->toBeFalse();
});

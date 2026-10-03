<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefParser;
use App\Core\AgenticAi\Services\KnowledgePromptReader;

it('parses function_call items from Responses output', function (): void {
    $parsed = app(CaseAgentBriefParser::class)->functionCallsFromResponse(caseAgentResponsesBody([
        caseAgentResponsesFunctionCall(
            'get_doc_07_red_flags_and_precautions_general',
            'safety',
            'call_07',
        ),
        caseAgentResponsesMessage('ignore this prose'),
    ]));

    expect($parsed)->toHaveCount(1)
        ->and($parsed[0]['call_id'])->toBe('call_07')
        ->and($parsed[0]['name'])->toBe('get_doc_07_red_flags_and_precautions_general')
        ->and($parsed[0]['arguments']['reason'])->toBe('safety');
});

it('ignores chat-completions choices payloads', function (): void {
    $parsed = app(CaseAgentBriefParser::class)->functionCallsFromResponse([
        'choices' => [[
            'message' => [
                'content' => json_encode([
                    'tool_calls' => [
                        [
                            'type' => 'function',
                            'function' => [
                                'name' => 'get_doc_12_ai_rules',
                                'arguments' => ['reason' => 'rules'],
                            ],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
            ],
        ]],
    ]);

    expect($parsed)->toBe([]);
});

it('reads clinic markdown from Responses output', function (): void {
    $markdown = app(CaseAgentBriefParser::class)->markdownFromResponse(caseAgentResponsesBody([
        caseAgentResponsesMessage("## EN\n### Do now\nTreat as routine."),
    ]));

    expect($markdown)->toBe("## EN\n### Do now\nTreat as routine.");
});

it('keeps hashed headings as separate cards', function (): void {
    $localized = app(CaseAgentBriefParser::class)->localizedSections(
        "# Case brief\n\n## Do now\nTreat as routine.\n\n## Picture\nPersistent mechanical LBP.\n",
    );

    expect($localized['en'])->toHaveCount(2)
        ->and($localized['en'][0]['heading'])->toBe('Do now')
        ->and($localized['en'][1]['heading'])->toBe('Picture');
});

it('unwraps stored EN/AR wrapper cards into clinic cards', function (): void {
    $localized = app(CaseAgentBriefParser::class)->localizedFromStored([
        [
            'heading' => 'EN',
            'body' => "### Do now\nTreat as routine.\n\n### Picture\nPersistent LBP.",
        ],
        [
            'heading' => 'AR',
            'body' => "### افعل الآن\nعلاج روتيني.",
        ],
    ]);

    expect($localized['en'])->toHaveCount(2)
        ->and($localized['en'][0]['heading'])->toBe('Do now')
        ->and($localized['ar'][0]['heading'])->toBe('افعل الآن');
});

it('splits english and arabic clinic cards', function (): void {
    $localized = app(CaseAgentBriefParser::class)->localizedSections(<<<'MD'
# Case brief

## EN

### Do now
Treat as routine.

### Picture
Persistent mechanical LBP.

## AR

### افعل الآن
علاج روتيني.

### الصورة
ألم قطني ميكانيكي مستمر.
MD);

    expect($localized['en'])->toHaveCount(2)
        ->and($localized['en'][0]['heading'])->toBe('Do now')
        ->and($localized['ar'])->toHaveCount(2)
        ->and($localized['ar'][0]['heading'])->toBe('افعل الآن');
});

it('does not ask request 2 for a say card', function (): void {
    $prompt = app(KnowledgePromptReader::class)->secondRequestPrompt();

    expect($prompt)
        ->toContain('exactly the 5 headings')
        ->toContain('Never write ### Say')
        ->toContain('CASE PAYLOAD (TOON)')
        ->not->toContain('(same facts as Say)')
        ->not->toContain('Words they can read out')
        ->not->toContain('previous_response_id');
});

it('drops say cards from clinic output', function (): void {
    $localized = app(CaseAgentBriefParser::class)->localizedSections(<<<'MD'
## EN
### Do now
Treat as routine.

### Say
Do not show this.

### Gaps
Need a red-flag screen.

## AR
### افعل الآن
علاج روتيني.

### قل للمريض
لا تظهر هذا.
MD);

    expect(collect($localized['en'])->pluck('heading')->all())->toBe(['Do now', 'Gaps'])
        ->and(collect($localized['ar'])->pluck('heading')->all())->toBe(['افعل الآن']);
});

it('strips bullets into list lines', function (): void {
    expect(app(CaseAgentBriefParser::class)->linesFromBody("- This is a load-sensitive back.\n- Call if numbness starts."))
        ->toBe([
            'This is a load-sensitive back.',
            'Call if numbness starts.',
        ]);
});

it('stores a single Brief card when the model returns text without headings', function (): void {
    $localized = app(CaseAgentBriefParser::class)->localizedSections('Plain proposal without markdown headings.');

    expect($localized['en'])->toHaveCount(1)
        ->and($localized['en'][0]['heading'])->toBe('Brief')
        ->and($localized['en'][0]['body'])->toBe('Plain proposal without markdown headings.');
});

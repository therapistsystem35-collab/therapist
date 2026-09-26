<?php

declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function caseAgentResponsesFunctionCall(string $name, string $reason, string $callId): array
{
    return [
        'type' => 'function_call',
        'call_id' => $callId,
        'name' => $name,
        'arguments' => json_encode(['reason' => $reason], JSON_THROW_ON_ERROR),
    ];
}

/**
 * @return array<string, mixed>
 */
function caseAgentResponsesMessage(string $text): array
{
    return [
        'type' => 'message',
        'role' => 'assistant',
        'content' => [['type' => 'output_text', 'text' => $text]],
    ];
}

/**
 * @param  list<array<string, mixed>>  $output
 * @param  array<string, int>  $usage
 * @return array<string, mixed>
 */
function caseAgentResponsesBody(array $output, array $usage = [], string $id = 'resp_test'): array
{
    return [
        'id' => $id,
        'status' => 'completed',
        'output' => $output,
        'usage' => $usage,
    ];
}

function caseAgentBriefDefaultMarkdown(): string
{
    return <<<'MD'
# Case brief

## EN
### Do now
- Safety: routine. No red-flag screen on file.
- Limiter: load tolerance after walking.

### Picture
- Persistent overload picture around the knee.

### Plan
- Keep: walking, shorten hills.

### Say
Sore is OK. Sharp is not.

### Gaps
- No formal red-flag screen recorded.

### Call
Proposal only. Confidence: moderate.

## AR
### افعل الآن
- الأمان: روتيني.

### الصورة
- صورة حمل زائد حول الركبة.

### الخطة
- أبقِ المشي.

### قل للمريض
الوجع مقبول. الألم الحاد لا.

### النواقص
- لا يوجد فحص أعلام حمراء مسجّل.

### القرار
اقتراح فقط. الثقة: متوسطة.
MD;
}

/**
 * @return list<array<string, mixed>>
 */
function caseAgentBriefRequestOneOutput(): array
{
    return [
        caseAgentResponsesFunctionCall('get_doc_07_red_flags_and_precautions_general', 'safety', 'call_07'),
        caseAgentResponsesFunctionCall('get_doc_12_ai_rules', 'scope', 'call_12a'),
        caseAgentResponsesFunctionCall('get_doc_12_clinical_rules', 'gates', 'call_12c'),
        caseAgentResponsesFunctionCall('get_doc_10_assessment_reasoning', 'findings', 'call_10'),
        caseAgentResponsesFunctionCall('get_doc_unknown_skip_me', 'nope', 'call_unknown'),
    ];
}

function caseAgentBriefHttpFakes(): void
{
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');

    Illuminate\Support\Facades\Http::fake([
        'https://api.openai.com/v1/responses' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentResponsesBody(
                caseAgentBriefRequestOneOutput(),
                [
                    'prompt_tokens' => 111,
                    'completion_tokens' => 22,
                    'total_tokens' => 133,
                ],
                'resp_request_1',
            ))
            ->push(caseAgentResponsesBody(
                [caseAgentResponsesMessage(caseAgentBriefDefaultMarkdown())],
                [
                    'prompt_tokens' => 444,
                    'completion_tokens' => 55,
                    'total_tokens' => 499,
                ],
                'resp_request_2',
            )),
    ]);
}

function grantCaseAgentBriefAccess(int $therapistUserId, int $limit = 40, bool $active = true): App\Core\AgenticAi\Models\CaseAgentBriefLimit
{
    return App\Core\AgenticAi\Models\CaseAgentBriefLimit::query()->create([
        'therapist_id' => $therapistUserId,
        'request_limit' => $limit,
        'status' => $active
            ? App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus::Active
            : App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus::Inactive,
    ]);
}

function fakeCaseAgentBriefCompletions(): void
{
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');

    Illuminate\Support\Facades\Http::fake([
        'https://api.openai.com/v1/responses' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentResponsesBody(
                [
                    caseAgentResponsesFunctionCall('get_doc_07_red_flags_and_precautions_general', 'safety', 'call_07'),
                    caseAgentResponsesFunctionCall('get_doc_12_ai_rules', 'scope', 'call_12a'),
                    caseAgentResponsesFunctionCall('get_doc_12_clinical_rules', 'gates', 'call_12c'),
                    caseAgentResponsesFunctionCall('get_doc_10_assessment_reasoning', 'findings', 'call_10'),
                ],
                [],
                'resp_request_1',
            ))
            ->push(caseAgentResponsesBody(
                [caseAgentResponsesMessage("## EN\n### Do now\nTreat as routine.\n\n### Picture\nKnee pain after walking.\n\n### Say\n- This is a load-sensitive knee, not a dangerous one.\n\n## AR\n### افعل الآن\nعلاج روتيني.\n### قل للمريض\n- هذه ركبة حساسة للحمل وليست خطرة.\n")],
                [],
                'resp_request_2',
            )),
    ]);
}

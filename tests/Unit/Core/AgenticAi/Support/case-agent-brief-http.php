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

/**
 * @param  array<string, array<string, mixed>>  $answers
 * @param  array<string, int>  $usage
 * @return array<string, mixed>
 */
function caseAgentTypeSafeBody(array $answers, array $usage = []): array
{
    return [
        'model' => 'jev-latest',
        'answers' => $answers,
        'usage' => $usage !== [] ? $usage : [
            'input_tokens' => 111,
            'output_tokens' => 22,
        ],
    ];
}

/**
 * @return array<string, array<string, mixed>>
 */
function caseAgentBriefRouteAnswers(bool $selectCondition = true): array
{
    $answers = [
        'serious_pathology' => ['type' => 'noul', 'noul' => 0.1],
    ];

    foreach (array_keys(App\Core\AgenticAi\Services\CaseAgentBriefTypeSafeQuestions::optionalToolCriteria()) as $name) {
        $answers['need_'.$name] = [
            'type' => 'noul',
            'noul' => ($selectCondition && $name === 'get_doc_01_conditions_general') ? 0.9 : 0.1,
        ];
    }

    return $answers;
}

function caseAgentBriefQualityAnswers(float $noul = 0.9): array
{
    return [
        'usable' => ['type' => 'noul', 'noul' => $noul],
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
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    Illuminate\Support\Facades\Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentTypeSafeBody(caseAgentBriefRouteAnswers(), [
                'input_tokens' => 111,
                'output_tokens' => 22,
            ]))
            ->push(caseAgentTypeSafeBody(caseAgentBriefQualityAnswers(0.9)))
            ->whenEmpty(Illuminate\Support\Facades\Http::response(
                caseAgentTypeSafeBody(caseAgentBriefQualityAnswers(0.9)),
            )),
        'https://api.openai.com/v1/responses' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentResponsesBody(
                [caseAgentResponsesMessage(caseAgentBriefDefaultMarkdown())],
                [
                    'prompt_tokens' => 444,
                    'completion_tokens' => 55,
                    'total_tokens' => 499,
                ],
                'resp_request_2',
            ))
            ->whenEmpty(Illuminate\Support\Facades\Http::response(
                caseAgentResponsesBody(
                    [caseAgentResponsesMessage(caseAgentBriefDefaultMarkdown())],
                    [],
                    'resp_request_2_extra',
                ),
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
    caseAgentBriefHttpFakes();
}

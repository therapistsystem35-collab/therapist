<?php

declare(strict_types=1);

use App\Core\AgenticAi\DTO\CaseAgentBriefRequestTrace;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Services\OpenAiResponsesClient;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Facades\Http;

it('maps OpenAI status codes to safe sheet messages', function (int $status, string $message): void {
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');

    Http::fake([
        'https://api.openai.com/v1/responses' => Http::response(['error' => 'hidden'], $status),
    ]);

    expect(fn () => app(OpenAiResponsesClient::class)->respond([
        ['role' => 'user', 'content' => 'ping'],
    ]))->toThrow(CaseAgentBriefCannotGenerateException::class, $message);
})->with([
    [401, 'The case brief service is not configured.'],
    [404, 'The selected model is not available.'],
    [429, 'The case brief service is rate limited. Try again shortly.'],
    [400, 'The case brief service rejected the request.'],
    [503, 'The case brief service is unavailable.'],
]);

it('persists prompt and completion tokens for a traced response', function (): void {
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Pending,
    ]);

    Http::fake([
        'https://api.openai.com/v1/responses' => Http::response(caseAgentResponsesBody(
            [caseAgentResponsesMessage('ok')],
            [
                'input_tokens' => 12,
                'output_tokens' => 3,
                'total_tokens' => 15,
            ],
        )),
    ]);

    app(OpenAiResponsesClient::class)->respond(
        [['role' => 'user', 'content' => 'ping']],
        null,
        'request_1',
        new CaseAgentBriefRequestTrace(
            briefId: (int) $brief->id,
            injuryId: (int) $case->id,
            patientId: (int) $patient->id,
            therapistId: (int) $therapist->user_id,
            label: 'request_1',
        ),
        'resp_prev',
        'Write the clinic card.',
    );

    $row = CaseAgentBriefRequest::query()->where('case_agent_brief_id', $brief->id)->first();

    expect($row)->not->toBeNull()
        ->and($row->status)->toBe(CaseAgentBriefRequestStatus::Success)
        ->and($row->prompt_tokens)->toBe(12)
        ->and($row->completion_tokens)->toBe(3)
        ->and($row->total_tokens)->toBe(15)
        ->and($row->request_messages[0]['content'] ?? null)->toBe('ping')
        ->and($row->response_body['content'] ?? null)->toBe('ok')
        ->and($row->response_body['id'] ?? null)->toBe('resp_test');

    Http::assertSent(function ($request): bool {
        $payload = $request->data();

        return str_ends_with((string) $request->url(), '/responses')
            && ($payload['store'] ?? false) === true
            && isset($payload['input'])
            && ($payload['previous_response_id'] ?? null) === 'resp_prev'
            && ($payload['instructions'] ?? null) === 'Write the clinic card.'
            && ($payload['metadata']['label'] ?? null) === 'request_1';
    });
});

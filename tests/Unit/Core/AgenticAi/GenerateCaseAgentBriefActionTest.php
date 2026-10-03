<?php

declare(strict_types=1);

use App\Core\AgenticAi\Actions\QueueCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Jobs\GenerateCaseAgentBriefJob;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

function caseAgentBriefData(int $patientId, int $caseId, int $therapistUserId): LoadCaseAgentContextData
{
    return new LoadCaseAgentContextData(
        patientId: $patientId,
        caseId: $caseId,
        actingTherapistId: $therapistUserId,
    );
}

it('generates and stores a ready brief from Jev routing plus OpenAI write', function (): void {
    caseAgentBriefHttpFakes();

    $therapist = makeTherapistProfile();
    grantCaseAgentBriefAccess((int) $therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Right knee pain',
        'body_area' => 'Knee',
    ]);

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
        (int) $case->id,
        (int) $therapist->user_id,
    );

    expect($brief)->not->toBeNull()
        ->and($brief->status)->toBe(CaseAgentBriefStatus::Ready)
        ->and($brief->attached_document_names)->toContain('get_doc_07_red_flags_and_precautions_general')
        ->and($brief->attached_document_names)->toContain('get_doc_01_conditions_general')
        ->and($brief->attached_document_names)->not->toContain('get_doc_unknown_skip_me')
        ->and($brief->brief_sections['en'][0]['heading'])->toBe('Do now')
        ->and($brief->brief_sections['ar'][0]['heading'])->toBe('افعل الآن')
        ->and(collect($brief->brief_sections['en'])->pluck('heading'))->not->toContain('Say')
        ->and(collect($brief->brief_sections['ar'])->pluck('heading'))->not->toContain('قل للمريض')
        ->and($brief->brief_markdown)->toContain('### Call')
        ->and($brief->request_context)->toBeArray()
        ->and($brief->has_request_context)->toBeTrue()
        ->and($brief->preview)->not->toBe('')
        ->and($brief->request_context['patient_id'])->toBe((int) $patient->id)
        ->and($brief->request_context['case_id'])->toBe((int) $case->id)
        ->and(json_encode($brief->brief_sections))->not->toContain('secret.pdf')
        ->and(app(CaseAgentBriefUsageRepository::class)->snapshot((int) $therapist->user_id)->used)->toBe(1);

    $rows = CaseAgentBriefRequest::query()->where('case_agent_brief_id', $brief->id)->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->label)->toBe('request_1')
        ->and($rows[0]->status)->toBe(CaseAgentBriefRequestStatus::Success)
        ->and($rows[0]->prompt_tokens)->toBe(111)
        ->and($rows[0]->completion_tokens)->toBe(22)
        ->and($rows[0]->total_tokens)->toBe(133)
        ->and(is_array($rows[0]->request_messages))->toBeTrue()
        ->and($rows[1]->label)->toBe('request_2')
        ->and($rows[1]->prompt_tokens)->toBe(444)
        ->and($rows[1]->completion_tokens)->toBe(55)
        ->and($rows[1]->total_tokens)->toBe(499);

    $bodies = Http::recorded();
    $typesafe = collect($bodies)->first(fn (array $pair): bool => str_ends_with($pair[0]->url(), '/systemone'));
    $openai = collect($bodies)->first(fn (array $pair): bool => str_ends_with($pair[0]->url(), '/responses'));
    $openaiData = $openai[0]->data();
    $openaiInput = json_encode($openaiData['input'] ?? []);

    expect($typesafe)->not->toBeNull()
        ->and($openai)->not->toBeNull()
        ->and($typesafe[0]->data()['questions'] ?? [])->toHaveKey('serious_pathology')
        ->and($openaiData['previous_response_id'] ?? null)->toBeNull()
        ->and($openaiData['store'] ?? false)->toBeTrue()
        ->and($openaiData['tools'] ?? null)->toBeNull()
        ->and($openaiInput)->toContain('CASE PAYLOAD (TOON):')
        ->and($openaiInput)->toContain('ATTACHED KNOWLEDGE DOCUMENTS:')
        ->and($openaiInput)->toContain('Write the clinic card now')
        ->and($openaiInput)->toContain('task: write_clinic_card')
        ->and($openaiInput)->not->toContain('task: therapist_case_brief');
});

it('writes a live checklist step before each remote request', function (): void {
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    $seen = [];

    Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$seen) {
        $url = $request->url();

        if (str_ends_with($url, '/systemone')) {
            $payload = $request->data();
            $questions = is_array($payload['questions'] ?? null) ? $payload['questions'] : [];

            if (array_key_exists('usable', $questions)) {
                return Http::response(caseAgentTypeSafeBody(caseAgentBriefQualityAnswers(0.9)));
            }

            $brief = CaseAgentBrief::query()->latest('id')->first();
            $seen[] = (int) ($brief?->step_index ?? -1);

            return Http::response(caseAgentTypeSafeBody(caseAgentBriefRouteAnswers()));
        }

        $brief = CaseAgentBrief::query()->latest('id')->first();
        $seen[] = (int) ($brief?->step_index ?? -1);

        return Http::response(caseAgentResponsesBody(
            [caseAgentResponsesMessage(caseAgentBriefDefaultMarkdown())],
            [],
            'resp_request_2',
        ));
    });

    $therapist = makeTherapistProfile();
    grantCaseAgentBriefAccess((int) $therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    expect($seen)->toBe([1, 3])
        ->and(app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            (int) $case->id,
            (int) $therapist->user_id,
        )?->status)->toBe(CaseAgentBriefStatus::Ready);
});

it('retries the clinic-card turn when request 2 returns empty text', function (): void {
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');
    config()->set('services.typesafe.key', 'test-typesafe-key');
    config()->set('services.typesafe.base_url', 'https://api.typesafe.ai/v1');
    config()->set('services.typesafe.model', 'jev-latest');

    Illuminate\Support\Facades\Http::fake([
        'https://api.typesafe.ai/v1/systemone' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentTypeSafeBody(caseAgentBriefRouteAnswers()))
            ->push(caseAgentTypeSafeBody(caseAgentBriefQualityAnswers(0.9)))
            ->whenEmpty(Illuminate\Support\Facades\Http::response(
                caseAgentTypeSafeBody(caseAgentBriefQualityAnswers(0.9)),
            )),
        'https://api.openai.com/v1/responses' => Illuminate\Support\Facades\Http::sequence()
            ->push(caseAgentResponsesBody([], ['output_tokens' => 4], 'resp_request_2_empty'))
            ->push(caseAgentResponsesBody(
                [caseAgentResponsesMessage(caseAgentBriefDefaultMarkdown())],
                [],
                'resp_request_2_retry',
            )),
    ]);

    $therapist = makeTherapistProfile();
    grantCaseAgentBriefAccess((int) $therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
        (int) $case->id,
        (int) $therapist->user_id,
    );

    expect($brief)->not->toBeNull()
        ->and($brief->status)->toBe(CaseAgentBriefStatus::Ready)
        ->and($brief->brief_sections['en'][0]['heading'])->toBe('Do now');
});

it('regenerates a ready brief and counts one request', function (): void {
    Bus::fake();

    $therapist = makeTherapistProfile();
    grantCaseAgentBriefAccess((int) $therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Ready,
        'attached_document_names' => ['get_doc_07_red_flags_and_precautions_general'],
        'request1_tool_calls' => [],
        'brief_markdown' => '## Do now\nKept',
        'brief_sections' => [['heading' => 'Do now', 'body' => 'Kept']],
    ]);

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    Bus::assertDispatched(GenerateCaseAgentBriefJob::class);
    expect(CaseAgentBrief::query()->where('injury_id', $case->id)->count())->toBe(2)
        ->and(CaseAgentBrief::query()->where('injury_id', $case->id)->where('status', CaseAgentBriefStatus::Archived)->count())->toBe(1)
        ->and(CaseAgentBrief::query()->where('injury_id', $case->id)->where('status', CaseAgentBriefStatus::Pending)->count())->toBe(1)
        ->and(app(CaseAgentBriefUsageRepository::class)->snapshot((int) $therapist->user_id)->used)->toBe(1);
});

it('stops a therapist after the request limit', function (): void {
    Bus::fake();

    $therapist = makeTherapistProfile();
    grantCaseAgentBriefAccess((int) $therapist->user_id, 1);
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $therapist->user_id,
        'used_count' => 1,
    ]);

    expect(fn () => app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    )))->toThrow(CaseAgentBriefLimitReachedException::class);

    expect(CaseAgentBrief::query()->count())->toBe(0)
        ->and(app(CaseAgentBriefUsageRepository::class)->snapshot((int) $therapist->user_id)->used)->toBe(1);
});

it('does not queue a brief when the therapist has no active access', function (): void {
    Bus::fake();

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    expect(fn () => app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    )))->toThrow(App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException::class);

    expect(CaseAgentBrief::query()->count())->toBe(0)
        ->and(app(CaseAgentBriefUsageRepository::class)->snapshot((int) $therapist->user_id)->enabled)->toBeFalse();
});

it('does not generate for another therapist case', function (): void {
    $owner = makeTherapistProfile();
    $other = makeTherapistProfile();
    $patient = makePatient((int) $owner->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    expect(fn () => app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $other->user_id,
    )))->toThrow(App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException::class);

    expect(CaseAgentBrief::query()->count())->toBe(0);
});

it('re-dispatches a stale pending brief instead of leaving it hung', function (): void {
    Bus::fake();
    Carbon::setTestNow('2026-09-26 12:00:00');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Pending,
    ]);

    Carbon::setTestNow('2026-09-26 12:05:00');

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    Bus::assertDispatched(GenerateCaseAgentBriefJob::class);
    expect($brief->fresh()->status)->toBe(CaseAgentBriefStatus::Pending);
});

it('does not re-dispatch a fresh pending brief', function (): void {
    Bus::fake();

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Pending,
    ]);

    app(QueueCaseAgentBriefAction::class)->execute(caseAgentBriefData(
        (int) $patient->id,
        (int) $case->id,
        (int) $therapist->user_id,
    ));

    Bus::assertNotDispatched(GenerateCaseAgentBriefJob::class);
    expect(app(CaseAgentBriefUsageRepository::class)->snapshot((int) $therapist->user_id)->used)->toBe(0);
});

it('marks a stale pending brief failed so Start can retry', function (): void {
    Carbon::setTestNow('2026-09-26 12:00:00');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Pending,
    ]);

    Carbon::setTestNow('2026-09-26 12:05:00');

    $expired = app(CaseAgentBriefRepository::class)->expireStalePending($brief);

    expect($expired->status)->toBe(CaseAgentBriefStatus::Failed)
        ->and($expired->failed_message)->toBe('The case brief timed out. Try again.');
});

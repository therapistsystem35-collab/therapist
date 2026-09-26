<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefResult;
use App\Core\AgenticAi\DTO\OpenAiRequestTrace;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;

final class CaseAgentBriefGenerator
{
    public function __construct(
        private readonly OpenAiResponsesClient $openAiResponsesClient,
        private readonly KnowledgePromptReader $promptReader,
        private readonly KnowledgeDocumentResolver $documentResolver,
        private readonly CaseAgentBriefParser $briefParser,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
        private readonly ToonPayloadEncoder $toonEncoder,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @param  callable(int): void|null  $onStep
     */
    public function generate(
        array $context,
        int $briefId,
        int $actingTherapistId,
        ?callable $onStep = null,
    ): CaseAgentBriefResult {
        $advance = static function (int $step) use ($onStep): void {
            if ($onStep !== null) {
                $onStep($step);
            }
        };

        $this->debugLogger->event('generate.context', $this->contextSummary($context));

        $advance(1);

        $trace = new OpenAiRequestTrace(
            briefId: $briefId,
            injuryId: (int) ($context['case_id'] ?? 0),
            patientId: (int) ($context['patient_id'] ?? 0),
            therapistId: $actingTherapistId,
            label: 'request_1',
        );

        $requestOne = $this->openAiResponsesClient->respond(
            [
                ['role' => 'system', 'content' => $this->promptReader->firstRequestPrompt()],
                ['role' => 'user', 'content' => $this->toonEncoder->encode($this->requestOnePayload($context))],
            ],
            $this->documentResolver->tools(),
            'request_1',
            $trace,
        );

        $toolCalls = $this->briefParser->functionCallsFromResponse($requestOne);
        $advance(2);
        $documents = $this->documentResolver->resolve($toolCalls);

        $this->debugLogger->event('request_1.parsed', [
            'tool_call_count' => count($toolCalls),
        ]);
        $this->debugLogger->documents('documents.attached', $documents);

        if ($toolCalls === [] || $documents === []) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $previousResponseId = trim((string) ($requestOne['id'] ?? ''));
        $outputs = $this->functionOutputs($toolCalls, $documents);

        if ($previousResponseId === '' || $outputs === []) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $writeTurn = [
            'role' => 'user',
            'content' => 'Write the clinic card now. Use only the documents that were returned. Skip any that were not available.',
        ];

        $advance(3);

        $requestTwo = $this->openAiResponsesClient->respond(
            [...$outputs, $writeTurn],
            null,
            'request_2',
            new OpenAiRequestTrace(
                briefId: $briefId,
                injuryId: $trace->injuryId,
                patientId: $trace->patientId,
                therapistId: $actingTherapistId,
                label: 'request_2',
            ),
            $previousResponseId,
            $this->promptReader->secondRequestPrompt(),
        );

        $advance(4);

        $markdown = $this->briefParser->markdownFromResponse($requestTwo);
        $sections = $this->briefParser->localizedSections($markdown);

        if ($markdown === '' || ($sections['en'] === [] && $sections['ar'] === [])) {
            $retryId = trim((string) ($requestTwo['id'] ?? ''));

            if ($retryId !== '') {
                $retry = $this->openAiResponsesClient->respond(
                    [$writeTurn],
                    null,
                    'request_2',
                    new OpenAiRequestTrace(
                        briefId: $briefId,
                        injuryId: $trace->injuryId,
                        patientId: $trace->patientId,
                        therapistId: $actingTherapistId,
                        label: 'request_2',
                    ),
                    $retryId,
                    $this->promptReader->secondRequestPrompt(),
                );
                $markdown = $this->briefParser->markdownFromResponse($retry);
                $sections = $this->briefParser->localizedSections($markdown);
            }
        }

        if ($markdown === '' || ($sections['en'] === [] && $sections['ar'] === [])) {
            throw new CaseAgentBriefCannotGenerateException('The model returned an empty brief. Try again.');
        }

        $advance(5);

        $this->debugLogger->event('generate.ready', [
            'section_count' => count($sections['en']) + count($sections['ar']),
            'markdown_chars' => strlen($markdown),
        ]);

        return new CaseAgentBriefResult(
            toolCalls: $toolCalls,
            attachedDocumentNames: array_values(array_map(
                static fn (array $document): string => $document['name'],
                $documents,
            )),
            markdown: $markdown,
            sections: $sections,
            context: $context,
        );
    }

    /**
     * @param  list<array{call_id?: string, name?: string, arguments?: array<string, mixed>}>  $toolCalls
     * @param  list<array{name: string, path: string, content: string}>  $documents
     * @return list<array{type: string, call_id: string, output: string}>
     */
    private function functionOutputs(array $toolCalls, array $documents): array
    {
        $byName = [];

        foreach ($documents as $document) {
            $byName[$document['name']] = $document['content'];
        }

        $outputs = [];

        foreach ($toolCalls as $call) {
            if (! is_array($call)) {
                continue;
            }

            $callId = trim((string) ($call['call_id'] ?? ''));
            $name = trim((string) ($call['name'] ?? ''));

            if ($callId === '') {
                continue;
            }

            $outputs[] = [
                'type' => 'function_call_output',
                'call_id' => $callId,
                'output' => $byName[$name] ?? 'Skipped. Use the documents that were returned.',
            ];
        }

        return $outputs;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function requestOnePayload(array $context): array
    {
        return [
            'task' => 'prepare_document_tools',
            'locale' => 'en',
            ...$context,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, int|string>
     */
    private function contextSummary(array $context): array
    {
        $health = is_array($context['health_profile'] ?? null) ? $context['health_profile'] : [];
        $sessions = is_array($context['sessions'] ?? null) ? $context['sessions'] : [];
        $assessments = is_array($context['case_assessments_templates'] ?? null)
            ? $context['case_assessments_templates']
            : [];

        return [
            'patient_id' => (int) ($context['patient_id'] ?? 0),
            'case_id' => (int) ($context['case_id'] ?? 0),
            'session_count' => count($sessions),
            'assessment_count' => count($assessments),
            'health_profile' => implode(', ', array_keys($health)) ?: '-',
        ];
    }
}

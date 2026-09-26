<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefResult;
use App\Core\AgenticAi\DTO\OpenAiChatTrace;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;

final class CaseAgentBriefGenerator
{
    public function __construct(
        private readonly OpenAiChatClient $openAiChatClient,
        private readonly KnowledgePromptReader $promptReader,
        private readonly KnowledgeDocumentResolver $documentResolver,
        private readonly CaseAgentRequestOneParser $requestOneParser,
        private readonly CaseAgentBriefParser $briefParser,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
        private readonly ToonPayloadEncoder $toonEncoder,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function generate(array $context, int $briefId, int $actingTherapistId): CaseAgentBriefResult
    {
        $this->debugLogger->event('generate.context', $this->contextSummary($context));

        $trace = new OpenAiChatTrace(
            briefId: $briefId,
            injuryId: (int) ($context['case_id'] ?? 0),
            patientId: (int) ($context['patient_id'] ?? 0),
            therapistId: $actingTherapistId,
            label: 'request_1',
        );

        $requestOne = $this->openAiChatClient->chat(
            [
                ['role' => 'system', 'content' => $this->promptReader->firstRequestPrompt()],
                ['role' => 'user', 'content' => $this->encodeUserPayload($this->requestOnePayload($context))],
            ],
            $this->documentResolver->tools(),
            'request_1',
            $trace,
        );

        $parsed = $this->requestOneParser->parse($requestOne);
        $documents = $this->documentResolver->resolve($parsed['tool_calls']);

        $this->debugLogger->event('request_1.parsed', [
            'safety_attention' => $parsed['safety_attention'],
            'tool_call_count' => count($parsed['tool_calls']),
        ]);
        $this->debugLogger->documents('documents.attached', $documents);

        if ($documents === []) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $requestTwo = $this->openAiChatClient->chat(
            [
                ['role' => 'system', 'content' => $this->promptReader->secondRequestPrompt()],
                ['role' => 'user', 'content' => $this->encodeUserPayload($this->requestTwoPayload(
                    $context,
                    $parsed['safety_attention'],
                    $documents,
                ))],
                ['role' => 'user', 'content' => $this->documentsMessage($documents)],
            ],
            null,
            'request_2',
            new OpenAiChatTrace(
                briefId: $briefId,
                injuryId: $trace->injuryId,
                patientId: $trace->patientId,
                therapistId: $actingTherapistId,
                label: 'request_2',
            ),
        );

        $markdown = $this->briefParser->markdownFromResponse($requestTwo);
        $sections = $this->briefParser->localizedSections($markdown);

        if ($markdown === '' || ($sections['en'] === [] && $sections['ar'] === [])) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $this->debugLogger->event('generate.ready', [
            'section_count' => count($sections['en']) + count($sections['ar']),
            'markdown_chars' => strlen($markdown),
            'safety_attention' => $parsed['safety_attention'],
        ]);

        return new CaseAgentBriefResult(
            safetyAttention: $parsed['safety_attention'],
            toolCalls: $parsed['tool_calls'],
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
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function requestOnePayload(array $context): array
    {
        return [
            'task' => 'prepare_document_tools',
            'request_n' => 1,
            'intended_request_2_task' => 'treatment_plan',
            'locale' => 'en',
            ...$context,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<array{name: string, path: string, content: string}>  $documents
     * @return array<string, mixed>
     */
    private function requestTwoPayload(array $context, string $safetyAttention, array $documents): array
    {
        return [
            'task' => 'therapist_case_brief',
            'request_n' => 2,
            'intended_request_2_task' => 'treatment_plan',
            'safety_attention' => $safetyAttention,
            'locale' => 'en',
            'attached_documents' => array_map(
                static fn (array $document): array => [
                    'name' => $document['name'],
                    'path' => $document['path'],
                ],
                $documents,
            ),
            ...$context,
        ];
    }

    /**
     * @param  list<array{name: string, path: string, content: string}>  $documents
     */
    private function documentsMessage(array $documents): string
    {
        $blocks = [];

        foreach ($documents as $document) {
            $blocks[] = '### '.$document['name']."\n\n".$document['content'];
        }

        return "Attached knowledge documents:\n\n".implode("\n\n", $blocks);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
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

    private function encodeUserPayload(array $payload): string
    {
        return $this->toonEncoder->encode($payload);
    }
}

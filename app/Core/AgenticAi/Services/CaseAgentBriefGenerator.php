<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefRequestTrace;
use App\Core\AgenticAi\DTO\CaseAgentBriefResult;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;

final class CaseAgentBriefGenerator
{
    public function __construct(
        private readonly OpenAiResponsesClient $openAiResponsesClient,
        private readonly KnowledgePromptReader $promptReader,
        private readonly KnowledgeDocumentResolver $documentResolver,
        private readonly CaseAgentBriefParser $briefParser,
        private readonly CaseAgentBriefDocumentRouter $documentRouter,
        private readonly CaseAgentBriefSectionRecovery $sectionRecovery,
        private readonly CaseAgentBriefQualityGate $qualityGate,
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

        $routeTrace = new CaseAgentBriefRequestTrace(
            briefId: $briefId,
            injuryId: (int) ($context['case_id'] ?? 0),
            patientId: (int) ($context['patient_id'] ?? 0),
            therapistId: $actingTherapistId,
            label: 'request_1',
        );

        $documentNames = $this->documentRouter->route($context, $routeTrace);
        $advance(2);
        $documents = $this->documentResolver->resolve($documentNames);

        $this->debugLogger->event('request_1.selected', [
            'document_count' => count($documentNames),
        ]);
        $this->debugLogger->documents('documents.attached', $documents);

        if ($documentNames === [] || $documents === []) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $selectedNames = array_values(array_map(
            static fn (array $document): string => $document['name'],
            $documents,
        ));
        $writeInput = $this->writeInput($context, $documents);
        $writeTrace = new CaseAgentBriefRequestTrace(
            briefId: $briefId,
            injuryId: (int) ($context['case_id'] ?? 0),
            patientId: (int) ($context['patient_id'] ?? 0),
            therapistId: $actingTherapistId,
            label: 'request_2',
        );
        $instructions = $this->promptReader->secondRequestPrompt();

        $advance(3);

        $requestTwo = $this->openAiResponsesClient->respond(
            $writeInput,
            null,
            'request_2',
            $writeTrace,
            null,
            $instructions,
        );

        $advance(4);

        [$markdown, $sections] = $this->parseClinicCard(
            $this->briefParser->markdownFromResponse($requestTwo),
        );
        $accepted = $this->qualityGate->passes($markdown, $sections);

        if (! $accepted) {
            $retry = $this->openAiResponsesClient->respond(
                $writeInput,
                null,
                'request_2',
                new CaseAgentBriefRequestTrace(
                    briefId: $briefId,
                    injuryId: $writeTrace->injuryId,
                    patientId: $writeTrace->patientId,
                    therapistId: $actingTherapistId,
                    label: 'request_2',
                ),
                null,
                $instructions,
            );
            [$markdown, $sections] = $this->parseClinicCard(
                $this->briefParser->markdownFromResponse($retry),
            );
            $accepted = $this->qualityGate->passes($markdown, $sections);
        }

        if ($markdown === '' || ($sections['en'] === [] && $sections['ar'] === []) || ! $accepted) {
            throw new CaseAgentBriefCannotGenerateException('The model returned an empty brief. Try again.');
        }

        $advance(5);

        $this->debugLogger->event('generate.ready', [
            'section_count' => count($sections['en']) + count($sections['ar']),
            'markdown_chars' => strlen($markdown),
        ]);

        return new CaseAgentBriefResult(
            selectedDocumentNames: $selectedNames,
            markdown: $markdown,
            sections: $sections,
            context: $context,
        );
    }

    /**
     * @return array{0: string, 1: array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}}
     */
    private function parseClinicCard(string $markdown): array
    {
        $sections = $this->briefParser->localizedSections($markdown);

        if ($this->sectionRecovery->needsRecovery($sections, $markdown)) {
            $sections = $this->sectionRecovery->recover($markdown);
        }

        return [$markdown, $sections];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<array{name: string, path: string, content: string}>  $documents
     * @return list<array{role: string, content: string}>
     */
    private function writeInput(array $context, array $documents): array
    {
        $docParts = [];

        foreach ($documents as $document) {
            $docParts[] = '### '.$document['name']."\n".$document['content'];
        }

        $user = implode("\n\n", [
            'CASE PAYLOAD (TOON):',
            $this->toonEncoder->encode($this->writePayload($context)),
            'ATTACHED KNOWLEDGE DOCUMENTS:',
            implode("\n\n", $docParts),
            'Write the clinic card now. Use only the documents that were returned. Skip any that were not available.',
        ]);

        return [
            ['role' => 'user', 'content' => $user],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function writePayload(array $context): array
    {
        return [
            'task' => 'write_clinic_card',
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

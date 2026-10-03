<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\OpenAiRequestTrace;

final class CaseAgentBriefDocumentRouter
{
    public function __construct(
        private readonly TypeSafeSystemOneClient $typeSafeClient,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return list<array{call_id: string, name: string, arguments: array<string, mixed>}>
     */
    public function route(array $context, ?OpenAiRequestTrace $trace = null): array
    {
        $alwaysOn = $this->alwaysOnNames();
        $optional = CaseAgentBriefTypeSafeQuestions::optionalToolCriteria();
        $questions = [
            'serious_pathology' => CaseAgentBriefTypeSafeQuestions::seriousPathologyNoul(),
        ];

        foreach ($optional as $name => $when) {
            $questions['need_'.$name] = CaseAgentBriefTypeSafeQuestions::optionalToolNoul($name, $when);
        }

        $response = $this->typeSafeClient->decide(
            $this->compactState($context),
            $questions,
            'request_1',
            $trace,
        );

        $answers = is_array($response['answers'] ?? null) ? $response['answers'] : [];
        $selected = $alwaysOn;
        $optionalScores = [];

        foreach ($optional as $name => $_) {
            $noul = $this->noulValue($answers['need_'.$name] ?? null);

            if ($noul >= CaseAgentBriefTypeSafeQuestions::DOC_NEED_THRESHOLD) {
                $optionalScores[$name] = $noul;
            }
        }

        arsort($optionalScores);

        $maxOptionals = max(
            0,
            CaseAgentBriefTypeSafeQuestions::MAX_TOTAL_DOCUMENTS - count($alwaysOn),
        );

        foreach (array_slice(array_keys($optionalScores), 0, $maxOptionals) as $name) {
            if (! in_array($name, $selected, true)) {
                $selected[] = $name;
            }
        }

        if ($this->noulValue($answers['serious_pathology'] ?? null) >= CaseAgentBriefTypeSafeQuestions::DOC_NEED_THRESHOLD
            && ! in_array('get_doc_07_red_flags_and_precautions_general', $selected, true)
        ) {
            array_unshift($selected, 'get_doc_07_red_flags_and_precautions_general');
        }

        $toolCalls = [];

        foreach (array_values($selected) as $index => $name) {
            $toolCalls[] = [
                'call_id' => 'call_jev_'.($index + 1),
                'name' => $name,
                'arguments' => ['reason' => 'jev_route'],
            ];
        }

        $this->debugLogger->event('request_1.routed', [
            'tool_call_count' => count($toolCalls),
            'optional_selected' => count($optionalScores) > 0
                ? implode(',', array_slice(array_keys($optionalScores), 0, $maxOptionals))
                : '-',
        ]);

        return $toolCalls;
    }

    /**
     * @return list<string>
     */
    private function alwaysOnNames(): array
    {
        $path = base_path('docs/[13] Agentic AI/[13.3] Tools/document-tool-map.json');
        $raw = is_file($path) ? file_get_contents($path) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $tools = is_array($decoded) && is_array($decoded['tools'] ?? null) ? $decoded['tools'] : [];
        $names = [];

        foreach ($tools as $tool) {
            if (! is_array($tool) || ! ($tool['always'] ?? false)) {
                continue;
            }

            $name = trim((string) ($tool['name'] ?? ''));

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names !== [] ? $names : [
            'get_doc_07_red_flags_and_precautions_general',
            'get_doc_10_assessment_reasoning',
            'get_doc_12_ai_rules',
            'get_doc_12_clinical_rules',
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function compactState(array $context): array
    {
        $patient = is_array($context['patient_main'] ?? null) ? $context['patient_main'] : [];
        $case = is_array($context['case'] ?? null) ? $context['case'] : [];
        $subjective = is_array($context['subjective'] ?? null) ? $context['subjective'] : [];
        $health = is_array($context['health_profile'] ?? null) ? $context['health_profile'] : [];
        $sessions = is_array($context['sessions'] ?? null) ? $context['sessions'] : [];
        $assessments = is_array($context['case_assessments_templates'] ?? null)
            ? $context['case_assessments_templates']
            : [];

        return [
            'patient_id' => (int) ($context['patient_id'] ?? 0),
            'case_id' => (int) ($context['case_id'] ?? 0),
            'diagnosis' => $patient['diagnosis'] ?? $case['diagnose'] ?? $case['title'] ?? null,
            'body_area' => $case['body_area'] ?? $case['injury_type'] ?? null,
            'case_title' => $case['title'] ?? null,
            'clinical_note' => $this->truncate((string) ($patient['clinical_note'] ?? ''), 400),
            'subjective_keys' => array_keys(array_filter($subjective, static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== [])),
            'health_keys' => array_keys($health),
            'session_count' => count($sessions),
            'assessment_count' => count($assessments),
            'latest_session' => $sessions !== [] ? $this->truncateScalar($sessions[array_key_last($sessions)]) : null,
        ];
    }

    private function noulValue(mixed $answer): float
    {
        if (! is_array($answer)) {
            return 0.0;
        }

        return (float) ($answer['noul'] ?? 0.0);
    }

    private function truncate(string $value, int $max): string
    {
        $trimmed = trim($value);

        if (strlen($trimmed) <= $max) {
            return $trimmed;
        }

        return substr($trimmed, 0, $max);
    }

    private function truncateScalar(mixed $value): string
    {
        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

            return $this->truncate($encoded === false ? '' : $encoded, 500);
        }

        return $this->truncate((string) $value, 500);
    }
}

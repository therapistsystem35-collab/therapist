<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

final class CaseAgentBriefQualityGate
{
    public function __construct(
        private readonly TypeSafeSystemOneClient $typeSafeClient,
    ) {}

    /**
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}  $sections
     */
    public function passes(string $markdown, array $sections): bool
    {
        if (trim($markdown) === '' || ($sections['en'] === [] && $sections['ar'] === [])) {
            return false;
        }

        $state = [
            'markdown_preview' => mb_substr($markdown, 0, 4000),
            'en_headings' => array_values(array_map(
                static fn (array $card): string => (string) ($card['heading'] ?? ''),
                $sections['en'],
            )),
            'ar_headings' => array_values(array_map(
                static fn (array $card): string => (string) ($card['heading'] ?? ''),
                $sections['ar'],
            )),
            'en_count' => count($sections['en']),
            'ar_count' => count($sections['ar']),
        ];

        $response = $this->typeSafeClient->decide(
            $state,
            ['usable' => CaseAgentBriefTypeSafeQuestions::qualityGateNoul()],
            'quality_gate',
            null,
        );

        $answer = $response['answers']['usable'] ?? null;
        $noul = is_array($answer) ? (float) ($answer['noul'] ?? 0.0) : 0.0;

        return $noul >= CaseAgentBriefTypeSafeQuestions::QUALITY_GATE_THRESHOLD;
    }
}

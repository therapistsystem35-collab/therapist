<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Support\ClinicCardSchema;

final class CaseAgentBriefSectionRecovery
{
    public function __construct(
        private readonly CaseAgentBriefParser $parser,
    ) {}

    /**
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}  $sections
     */
    public function needsRecovery(array $sections, string $markdown): bool
    {
        if (trim($markdown) === '') {
            return false;
        }

        if ($sections['en'] === [] && $sections['ar'] === []) {
            return true;
        }

        $onlyBrief = count($sections['en']) === 1
            && ($sections['en'][0]['heading'] ?? '') === 'Brief'
            && $sections['ar'] === [];

        return $onlyBrief;
    }

    /**
     * @return array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}
     */
    public function recover(string $markdown): array
    {
        $blocks = $this->candidateBlocks($markdown);

        if ($blocks === []) {
            return $this->parser->localizedSections($markdown);
        }

        $buckets = [];
        $slotHeadings = ClinicCardSchema::slotHeadings();

        foreach ($blocks as $block) {
            $slot = $this->classifyBlock($block);

            if ($slot === null || ! isset($slotHeadings[$slot])) {
                continue;
            }

            $buckets[$slot] = trim(($buckets[$slot] ?? '')."\n".$block);
        }

        $en = [];
        $ar = [];

        foreach ($slotHeadings as $slot => $heading) {
            $body = trim($buckets[$slot] ?? '');

            if ($body === '') {
                continue;
            }

            $card = ['heading' => $heading, 'body' => $body];

            if (str_starts_with($slot, 'en_')) {
                $en[] = $card;
            } else {
                $ar[] = $card;
            }
        }

        if ($en === [] && $ar === []) {
            return $this->parser->localizedSections($markdown);
        }

        return ['en' => $en, 'ar' => $ar];
    }

    private function classifyBlock(string $block): ?string
    {
        $firstLine = $this->firstContentLine($block);

        if ($firstLine === '') {
            return null;
        }

        if (ClinicCardSchema::isNoiseHeading($firstLine)) {
            return null;
        }

        $normalized = mb_strtolower($firstLine);

        foreach (ClinicCardSchema::recoveryPrefixes() as $prefix => $slot) {
            $prefixNorm = mb_strtolower($prefix);

            if (str_starts_with($normalized, $prefixNorm)) {
                return $slot;
            }
        }

        return $this->classifyByKeywords($block);
    }

    private function classifyByKeywords(string $block): ?string
    {
        $haystack = mb_strtolower($block);
        $bestSlot = null;
        $bestScore = 0;

        foreach (ClinicCardSchema::recoveryKeywords() as $slot => $words) {
            $score = 0;

            foreach ($words as $word) {
                if (str_contains($haystack, mb_strtolower($word))) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestSlot = $slot;
            }
        }

        return $bestScore > 0 ? $bestSlot : null;
    }

    private function firstContentLine(string $block): string
    {
        $lines = preg_split('/\R/u', trim($block)) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);

            if ($trimmed === '') {
                continue;
            }

            return trim((string) preg_replace('/^#{1,3}\s+/u', '', $trimmed));
        }

        return '';
    }

    /**
     * @return list<string>
     */
    private function candidateBlocks(string $markdown): array
    {
        $parts = preg_split('/\n{2,}/', trim($markdown)) ?: [];
        $blocks = [];

        foreach ($parts as $part) {
            $trimmed = trim((string) $part);

            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^#{1,3}\s+/m', $trimmed) === 1) {
                foreach (preg_split('/(?=^#{1,3}\s+)/m', $trimmed) ?: [] as $headed) {
                    $headed = trim((string) $headed);

                    if ($headed !== '') {
                        $blocks[] = $headed;
                    }
                }

                continue;
            }

            $blocks[] = $trimmed;
        }

        return array_slice($blocks, 0, 40);
    }
}

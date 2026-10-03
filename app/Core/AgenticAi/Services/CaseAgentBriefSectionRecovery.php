<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

final class CaseAgentBriefSectionRecovery
{
    private const HEADINGS = [
        'en_do_now' => 'Do now',
        'en_picture' => 'Picture',
        'en_plan' => 'Plan',
        'en_gaps' => 'Gaps',
        'en_call' => 'Call',
        'ar_do_now' => 'افعل الآن',
        'ar_picture' => 'الصورة',
        'ar_plan' => 'الخطة',
        'ar_gaps' => 'النواقص',
        'ar_call' => 'القرار',
    ];

    public function __construct(
        private readonly TypeSafeSystemOneClient $typeSafeClient,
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

        $tagged = [];
        $questions = [];

        foreach ($blocks as $index => $block) {
            $id = 'B'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $tagged[] = $id.'| '.$block;
            $questions['slot_'.$id] = CaseAgentBriefTypeSafeQuestions::sectionSlotChoice($id);
        }

        $response = $this->typeSafeClient->decide(
            implode("\n\n", $tagged),
            $questions,
            'section_recovery',
            null,
        );

        $answers = is_array($response['answers'] ?? null) ? $response['answers'] : [];
        $buckets = [];

        foreach ($blocks as $index => $block) {
            $id = 'B'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $answer = $answers['slot_'.$id] ?? null;
            $slot = is_array($answer) ? (string) ($answer['choice'] ?? 'noise') : 'noise';

            if ($slot === 'noise' || ! isset(self::HEADINGS[$slot])) {
                continue;
            }

            $buckets[$slot] = trim(($buckets[$slot] ?? '')."\n".$block);
        }

        $en = [];
        $ar = [];

        foreach (self::HEADINGS as $slot => $heading) {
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

<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

final class CaseAgentBriefParser
{
    /**
     * @param  array<string, mixed>  $apiJson
     * @return list<array{call_id: string, name: string, arguments: array<string, mixed>}>
     */
    public function functionCallsFromResponse(array $apiJson): array
    {
        $calls = [];
        $output = is_array($apiJson['output'] ?? null) ? $apiJson['output'] : [];

        foreach ($output as $item) {
            if (! is_array($item) || ($item['type'] ?? '') !== 'function_call') {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $arguments = $item['arguments'] ?? [];

            if (is_string($arguments)) {
                $decoded = json_decode($arguments, true);
                $arguments = is_array($decoded) ? $decoded : ['reason' => $arguments];
            }

            if (! is_array($arguments)) {
                $arguments = [];
            }

            $calls[] = [
                'call_id' => (string) ($item['call_id'] ?? $item['id'] ?? ''),
                'name' => $name,
                'arguments' => $arguments,
            ];
        }

        return $calls;
    }

    /**
     * @param  array<string, mixed>  $apiJson
     */
    public function markdownFromResponse(array $apiJson): string
    {
        $direct = trim((string) ($apiJson['output_text'] ?? ''));

        if ($direct !== '') {
            return $direct;
        }

        $output = is_array($apiJson['output'] ?? null) ? $apiJson['output'] : [];
        $content = '';

        foreach ($output as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? '');

            if ($type === 'output_text') {
                $content .= (string) ($item['text'] ?? '');

                continue;
            }

            if ($type !== 'message') {
                continue;
            }

            foreach (is_array($item['content'] ?? null) ? $item['content'] : [] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'output_text') {
                    $content .= (string) ($part['text'] ?? '');
                }
            }
        }

        return trim($content);
    }

    /**
     * @return array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}
     */
    public function localizedSections(string $markdown): array
    {
        $trimmed = trim($markdown);

        if ($trimmed === '') {
            return ['en' => [], 'ar' => []];
        }

        $blocks = $this->localeBlocks($trimmed);

        if ($blocks['en'] !== '' || $blocks['ar'] !== '') {
            return [
                'en' => $this->cardsFromBlock($blocks['en']),
                'ar' => $this->cardsFromBlock($blocks['ar']),
            ];
        }

        $english = $this->splitCards($trimmed, 2);

        return [
            'en' => $english !== [] ? $english : $this->plainCard($trimmed),
            'ar' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $stored
     * @return array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}
     */
    public function localizedFromStored(mixed $stored): array
    {
        if (! is_array($stored)) {
            return ['en' => [], 'ar' => []];
        }

        if (array_key_exists('en', $stored) || array_key_exists('ar', $stored)) {
            return [
                'en' => $this->normalizeCards($stored['en'] ?? []),
                'ar' => $this->normalizeCards($stored['ar'] ?? []),
            ];
        }

        $unwrapped = $this->unwrapLocaleCards($stored);

        if ($unwrapped !== null) {
            return $unwrapped;
        }

        return [
            'en' => $this->normalizeCards($stored),
            'ar' => [],
        ];
    }

    public function isSayHeading(string $heading): bool
    {
        $normalized = mb_strtolower(trim($heading));

        return in_array($normalized, ['say', 'قل للمريض'], true);
    }

    /**
     * @return list<string>
     */
    public function linesFromBody(string $body): array
    {
        $lines = [];

        foreach (preg_split("/\r\n|\n|\r/", $body) ?: [] as $line) {
            $line = trim((string) preg_replace('/^[-*•–]\s+/u', '', trim($line)));

            if ($line === '') {
                continue;
            }

            $lines[] = $line;
        }

        $trimmed = trim($body);

        return $lines !== [] ? $lines : ($trimmed !== '' ? [$trimmed] : []);
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    public function sections(string $markdown): array
    {
        $localized = $this->localizedSections($markdown);

        return $localized['en'] !== [] ? $localized['en'] : $localized['ar'];
    }

    /**
     * @return array{en: string, ar: string}
     */
    private function localeBlocks(string $markdown): array
    {
        $blocks = ['en' => [], 'ar' => []];
        $current = null;

        foreach (preg_split("/\r\n|\n|\r/", $markdown) ?: [] as $line) {
            $locale = $this->localeMarker($line);

            if ($locale !== null) {
                $current = $locale;

                continue;
            }

            if ($current !== null) {
                $blocks[$current][] = $line;
            }
        }

        return [
            'en' => trim(implode("\n", $blocks['en'])),
            'ar' => trim(implode("\n", $blocks['ar'])),
        ];
    }

    private function localeMarker(string $line): ?string
    {
        if (preg_match('/^#{2,3}\s+(EN|English)\s*$/iu', $line) === 1) {
            return 'en';
        }

        if (preg_match('/^#{2,3}\s+(AR|Arabic|العربية)\s*$/iu', $line) === 1) {
            return 'ar';
        }

        return null;
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    private function cardsFromBlock(string $block): array
    {
        if ($block === '') {
            return [];
        }

        $cards = $this->splitCards($block, 3);

        if ($cards !== []) {
            return $cards;
        }

        return $this->splitCards($block, 2);
    }

    /**
     * @param  list<mixed>  $stored
     * @return array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}|null
     */
    private function unwrapLocaleCards(array $stored): ?array
    {
        $en = '';
        $ar = '';

        foreach ($stored as $section) {
            if (! is_array($section)) {
                continue;
            }

            $heading = strtolower(trim((string) ($section['heading'] ?? '')));
            $body = trim((string) ($section['body'] ?? ''));

            if (in_array($heading, ['en', 'english'], true)) {
                $en = $body;
            }

            if (in_array($heading, ['ar', 'arabic', 'العربية'], true)) {
                $ar = $body;
            }
        }

        if ($en === '' && $ar === '') {
            return null;
        }

        return [
            'en' => $this->cardsFromBlock($en),
            'ar' => $this->cardsFromBlock($ar),
        ];
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    private function splitCards(string $markdown, int $level): array
    {
        $trimmed = trim($markdown);
        $marks = str_repeat('#', $level);

        if ($trimmed === '' || preg_match('/^'.$marks.'\s+/m', $trimmed) !== 1) {
            return [];
        }

        $parts = preg_split('/^'.$marks.'\s+/m', $trimmed) ?: [];
        $sections = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '' || str_starts_with($part, '# ')) {
                continue;
            }

            $lines = preg_split("/\r\n|\n|\r/", $part) ?: [];
            $heading = trim((string) array_shift($lines));

            if ($heading === '' || $this->localeMarker($marks.' '.$heading) !== null || $this->isSayHeading($heading)) {
                continue;
            }

            $sections[] = [
                'heading' => $heading,
                'body' => trim(implode("\n", $lines)),
            ];
        }

        return $sections;
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    private function normalizeCards(mixed $sections): array
    {
        if (! is_array($sections)) {
            return [];
        }

        $normalized = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $heading = trim((string) ($section['heading'] ?? ''));
            $body = trim((string) ($section['body'] ?? ''));

            if ($heading === '' || $this->isSayHeading($heading)) {
                continue;
            }

            $normalized[] = [
                'heading' => $heading,
                'body' => $body,
            ];
        }

        return $normalized;
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    private function plainCard(string $markdown): array
    {
        return [[
            'heading' => 'Brief',
            'body' => $markdown,
        ]];
    }
}

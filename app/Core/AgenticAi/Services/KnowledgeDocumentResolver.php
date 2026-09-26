<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

final class KnowledgeDocumentResolver
{
    private const MAX_DOCUMENTS = 14;

    public const CHAR_LIMIT_PER_DOC = 12000;

    public const CHAR_LIMIT_PACK = 72000;

    public function __construct(
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function tools(): array
    {
        $path = base_path('docs/[13] Agentic AI/[13.3] Tools/document-tools.json');
        $decoded = $this->readJson($path);
        $tools = $decoded['tools'] ?? [];

        return is_array($tools) ? array_values($tools) : [];
    }

    /**
     * @param  list<array<string, mixed>>  $toolCalls
     * @return list<array{name: string, path: string, content: string}>
     */
    public function resolve(array $toolCalls): array
    {
        $map = $this->toolMap();
        $root = realpath(base_path('docs/[13] Agentic AI/[13.1] Documents Structure'));
        $attached = [];
        $seen = [];

        foreach ($toolCalls as $call) {
            if (count($attached) >= self::MAX_DOCUMENTS) {
                break;
            }

            $name = $this->functionName($call);

            if ($name === null || isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $mapped = $map[$name] ?? null;
            $relative = is_array($mapped) ? (string) ($mapped['path'] ?? '') : '';

            if ($relative === '') {
                $this->debugLogger->event('documents.unknown_tool', ['name' => $name]);

                continue;
            }

            $absolute = $this->absolutePath($root, $relative);

            if ($absolute === null) {
                $this->debugLogger->event('documents.missing', ['name' => $name]);

                continue;
            }

            $content = file_get_contents($absolute);

            if ($content === false || trim($content) === '') {
                continue;
            }

            $attached[] = [
                'name' => $name,
                'path' => $relative,
                'content' => $this->truncate($content),
                'always' => (bool) ($mapped['always'] ?? false),
            ];
        }

        return $this->capForRequestTwo($attached);
    }

    /**
     * @param  list<array{name: string, path: string, content: string, always?: bool}>  $documents
     * @return list<array{name: string, path: string, content: string}>
     */
    public function capForRequestTwo(array $documents): array
    {
        $normalized = [];

        foreach ($documents as $document) {
            $normalized[] = [
                'name' => (string) $document['name'],
                'path' => (string) $document['path'],
                'content' => $this->truncate((string) $document['content']),
                'always' => (bool) ($document['always'] ?? false),
            ];
        }

        return $this->capPack($normalized);
    }

    /**
     * @return array<string, array{path: string, always: bool}>
     */
    private function toolMap(): array
    {
        $path = base_path('docs/[13] Agentic AI/[13.3] Tools/document-tool-map.json');
        $decoded = $this->readJson($path);
        $tools = $decoded['tools'] ?? [];

        if (! is_array($tools)) {
            return [];
        }

        $map = [];

        foreach ($tools as $tool) {
            if (! is_array($tool)) {
                continue;
            }

            $name = isset($tool['name']) ? (string) $tool['name'] : '';
            $relative = isset($tool['path']) ? (string) $tool['path'] : '';

            if ($name !== '' && $relative !== '') {
                $map[$name] = [
                    'path' => $relative,
                    'always' => (bool) ($tool['always'] ?? false),
                ];
            }
        }

        return $map;
    }

    /**
     * @param  list<array{name: string, path: string, content: string, always: bool}>  $documents
     * @return list<array{name: string, path: string, content: string}>
     */
    private function capPack(array $documents): array
    {
        while ($this->packSize($documents) > self::CHAR_LIMIT_PACK && $documents !== []) {
            $dropIndex = $this->lastDroppableIndex($documents);

            if ($dropIndex === null) {
                break;
            }

            array_splice($documents, $dropIndex, 1);
        }

        return array_values(array_map(
            static fn (array $document): array => [
                'name' => $document['name'],
                'path' => $document['path'],
                'content' => $document['content'],
            ],
            $documents,
        ));
    }

    /**
     * @param  list<array{name: string, path: string, content: string, always?: bool}>  $documents
     */
    private function packSize(array $documents): int
    {
        return array_sum(array_map(
            static fn (array $document): int => strlen($document['content']),
            $documents,
        ));
    }

    /**
     * @param  list<array{name: string, path: string, content: string, always?: bool}>  $documents
     */
    private function lastDroppableIndex(array $documents): ?int
    {
        for ($index = count($documents) - 1; $index >= 0; $index--) {
            if (! ($documents[$index]['always'] ?? false)) {
                return $index;
            }
        }

        return null;
    }

    private function truncate(string $content): string
    {
        if (strlen($content) <= self::CHAR_LIMIT_PER_DOC) {
            return $content;
        }

        return substr($content, 0, self::CHAR_LIMIT_PER_DOC);
    }

    /**
     * @param  array<string, mixed>  $call
     */
    private function functionName(array $call): ?string
    {
        $function = $call['function'] ?? null;

        if (! is_array($function)) {
            return null;
        }

        $name = trim((string) ($function['name'] ?? ''));

        return $name !== '' ? $name : null;
    }

    private function absolutePath(?string $root, string $relative): ?string
    {
        if ($root === false || $root === null) {
            return null;
        }

        $candidate = realpath($root.DIRECTORY_SEPARATOR.$relative);

        if ($candidate === false || ! str_starts_with($candidate, $root)) {
            return null;
        }

        return $candidate;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $raw = file_get_contents($path);

        if ($raw === false) {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}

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
     * @param  list<string>  $documentNames
     * @return list<array{name: string, path: string, content: string}>
     */
    public function resolve(array $documentNames): array
    {
        $map = $this->toolMap();
        $structureRoot = (string) config(
            'agentic.documents.structure_root',
            'docs/[13] Agentic AI/[13.1] Documents Structure',
        );
        $root = realpath(base_path($structureRoot));
        $attached = [];
        $seen = [];

        foreach ($documentNames as $rawName) {
            if (count($attached) >= self::MAX_DOCUMENTS) {
                break;
            }

            $name = trim((string) $rawName);

            if ($name === '' || isset($seen[$name])) {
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
        $tools = config('agentic.documents.tools', []);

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
}

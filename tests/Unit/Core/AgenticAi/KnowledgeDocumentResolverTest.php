<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\KnowledgeDocumentResolver;


it('exposes Responses-native document tools', function (): void {
    $tools = app(KnowledgeDocumentResolver::class)->tools();

    expect($tools)->not->toBeEmpty()
        ->and($tools[0])->toHaveKeys(['type', 'name', 'description', 'parameters'])
        ->and($tools[0])->not->toHaveKey('function')
        ->and($tools[0]['name'])->toStartWith('get_doc_');
});

it('loads mapped markdown and drops unknown tool names', function (): void {
    $documents = app(KnowledgeDocumentResolver::class)->resolve([
        [
            'name' => 'get_doc_07_red_flags_and_precautions_general',
            'arguments' => ['reason' => 'safety'],
        ],
        [
            'name' => 'get_doc_unknown_skip_me',
            'arguments' => ['reason' => 'nope'],
        ],
    ]);

    expect($documents)->toHaveCount(1)
        ->and($documents[0]['name'])->toBe('get_doc_07_red_flags_and_precautions_general')
        ->and($documents[0]['content'])->toContain('#')
        ->and(strlen($documents[0]['content']))->toBeLessThanOrEqual(KnowledgeDocumentResolver::CHAR_LIMIT_PER_DOC);
});

it('truncates documents and drops lowest-priority extras when the pack is huge', function (): void {
    $chunk = str_repeat('a', KnowledgeDocumentResolver::CHAR_LIMIT_PER_DOC);
    $capped = app(KnowledgeDocumentResolver::class)->capForRequestTwo([
        ['name' => 'always-a', 'path' => 'a.md', 'content' => $chunk.$chunk, 'always' => true],
        ['name' => 'always-b', 'path' => 'b.md', 'content' => $chunk, 'always' => true],
        ['name' => 'extra-1', 'path' => 'c.md', 'content' => $chunk, 'always' => false],
        ['name' => 'extra-2', 'path' => 'd.md', 'content' => $chunk, 'always' => false],
        ['name' => 'extra-3', 'path' => 'e.md', 'content' => $chunk, 'always' => false],
        ['name' => 'extra-4', 'path' => 'f.md', 'content' => $chunk, 'always' => false],
        ['name' => 'extra-5', 'path' => 'g.md', 'content' => $chunk, 'always' => false],
        ['name' => 'extra-6', 'path' => 'h.md', 'content' => $chunk, 'always' => false],
    ]);

    $names = array_column($capped, 'name');
    $pack = array_sum(array_map(static fn (array $doc): int => strlen($doc['content']), $capped));

    expect($names)->toContain('always-a')
        ->and($names)->toContain('always-b')
        ->and($names)->not->toContain('extra-6')
        ->and(strlen($capped[0]['content']))->toBe(KnowledgeDocumentResolver::CHAR_LIMIT_PER_DOC)
        ->and($pack)->toBeLessThanOrEqual(KnowledgeDocumentResolver::CHAR_LIMIT_PACK);
});

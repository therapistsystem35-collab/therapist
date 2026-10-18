<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\KnowledgePromptReader;
use App\Core\AgenticAi\Services\ToonPayloadEncoder;

it('encodes clinical payload to toon without json keys', function (): void {
    $payload = [
        'task' => 'prepare_document_tools',
        'patient_id' => 1042,
        'case_id' => 331,
        'patient_main' => [
            'first_name' => 'Ada',
            'age' => 47,
            'diagnosis' => null,
        ],
        'sessions' => [
            ['id' => 1, 'title' => 'Visit 1', 'pain' => 4],
            ['id' => 2, 'title' => 'Visit 2', 'pain' => 2],
        ],
    ];

    $toon = app(ToonPayloadEncoder::class)->encode($payload);

    expect($toon)
        ->toContain('task: prepare_document_tools')
        ->toContain('patient_main:')
        ->toContain('sessions[2]')
        ->not->toContain('"patient_id"')
        ->and(strlen($toon))->toBeLessThan((int) strlen((string) json_encode($payload, JSON_UNESCAPED_UNICODE)));

    expect($toon)->toContain('patient_id: 1042');
});

it('tells both request prompts the case payload is toon', function (): void {
    $reader = app(KnowledgePromptReader::class);

    expect($reader->firstRequestPrompt())
        ->toContain('TOON (Token-Oriented Object Notation), not JSON')
        ->toContain('Document selection only')
        ->toContain('at most 6 documents')
        ->not->toContain('Output JSON only')
        ->and($reader->secondRequestPrompt())
        ->toContain('CASE PAYLOAD (TOON)')
        ->toContain('ATTACHED KNOWLEDGE DOCUMENTS')
        ->not->toContain('encoded as TOON (not JSON)');
});

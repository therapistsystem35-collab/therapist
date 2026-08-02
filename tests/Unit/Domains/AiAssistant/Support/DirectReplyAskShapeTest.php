<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\DetectAskShape;
use App\Domains\AiAssistant\Support\FormatDirectToolReply;
use App\Domains\AiAssistant\Support\IsBrowseSearchQuery;

it('detects list-shaped asks', function (string $message): void {
    expect(DetectAskShape::wantsList($message))->toBeTrue()
        ->and(DetectAskShape::wantsCount($message))->toBeFalse();
})->with([
    'can you mention me all patients name i have?',
    'list all my appointments',
    'show all exercises',
    'who are my patients',
]);

it('detects count-shaped asks', function (string $message): void {
    expect(DetectAskShape::wantsCount($message))->toBeTrue()
        ->and(DetectAskShape::wantsList($message))->toBeFalse();
})->with([
    'how many patients do I have?',
    'what is the total number of appointments',
    'count my open cases',
]);

it('detects identity follow-ups', function (string $message): void {
    expect(DetectAskShape::wantsIdentity($message))->toBeTrue();
})->with([
    'tell me what is his name',
    'what is her name?',
    'who is that?',
]);

it('blocks count tools from direct-replying list or identity asks', function (): void {
    expect(FormatDirectToolReply::format(
        'patientCount',
        ['count' => 1],
        'can you mention me all patients name i have?',
    ))->toBeNull()
        ->and(FormatDirectToolReply::format(
            'appointmentCount',
            ['count' => 3],
            'list all my appointments',
        ))->toBeNull()
        ->and(FormatDirectToolReply::format(
            'patientCount',
            ['count' => 1],
            'tell me what is his name',
        ))->toBeNull();
});

it('still direct-formats counts for count asks', function (): void {
    expect(FormatDirectToolReply::format(
        'patientCount',
        ['count' => 12, 'status' => 'active'],
        'how many patients do I have?',
    ))->toBe('You have 12 patients (active).');
});

it('never direct-formats empty lookup collections', function (): void {
    expect(FormatDirectToolReply::format(
        'searchPatients',
        ['patients' => []],
        'find Ahmed',
    ))->toBeNull();
});

it('direct-formats multi-match search when the ask is list-shaped', function (): void {
    expect(FormatDirectToolReply::format(
        'searchPatients',
        [
            'patients' => [
                ['id' => 1, 'name' => 'Ali', 'file_no' => 'P-0001'],
                ['id' => 2, 'name' => 'Sara', 'file_no' => 'P-0002'],
            ],
        ],
        'list all my patients',
    ))->toBe("Patients:\n- Ali (P-0001)\n- Sara (P-0002)");
});

it('leaves multi-match search for the LLM when not a list ask', function (): void {
    expect(FormatDirectToolReply::format(
        'searchPatients',
        [
            'patients' => [
                ['id' => 1, 'name' => 'Ali', 'file_no' => 'P-0001'],
                ['id' => 2, 'name' => 'Sara', 'file_no' => 'P-0002'],
            ],
        ],
        'find patient Ali',
    ))->toBeNull();
});

it('treats empty and sentinel queries as browse', function (string $query): void {
    expect(IsBrowseSearchQuery::matches($query))->toBeTrue();
})->with(['', '  ', 'all', '*', 'list', 'ANY']);

it('does not treat real search text as browse', function (): void {
    expect(IsBrowseSearchQuery::matches('Ahmed'))->toBeFalse()
        ->and(IsBrowseSearchQuery::matches('P-0001'))->toBeFalse();
});

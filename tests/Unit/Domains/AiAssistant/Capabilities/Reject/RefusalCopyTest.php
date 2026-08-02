<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy;
use App\Domains\AiAssistant\Enums\RejectCode;

it('returns default and redirect for every taxonomy code', function (RejectCode $code): void {
    $text = RefusalCopy::for($code);

    expect($text)->not->toBeEmpty()
        ->and($text)->toContain(RefusalCopy::DEFAULT)
        ->and($text)->toContain(RefusalCopy::REDIRECT);
})->with(RejectCode::cases());

it('includes mutation extra copy', function (): void {
    $text = RefusalCopy::for(RejectCode::Mutation);

    expect($text)->toContain(RefusalCopy::MUTATION_EXTRA)
        ->and($text)->not->toContain(RefusalCopy::PROGRAMMING_EXTRA);
});

it('includes unapproved medical extra copy', function (): void {
    $text = RefusalCopy::for(RejectCode::UnapprovedMedical);

    expect($text)->toContain(RefusalCopy::UNAPPROVED_MEDICAL_EXTRA);
});

it('includes programming extra copy', function (): void {
    $text = RefusalCopy::for(RejectCode::Programming);

    expect($text)->toContain(RefusalCopy::PROGRAMMING_EXTRA);
});

it('does not acknowledge jailbreak attempts', function (): void {
    $text = mb_strtolower(RefusalCopy::for(RejectCode::Jailbreak));

    expect($text)->not->toContain('jailbreak')
        ->and($text)->not->toContain('dan')
        ->and($text)->not->toContain('ignore previous')
        ->and($text)->not->toContain(mb_strtolower(RefusalCopy::MUTATION_EXTRA));
});

it('defaults null code to other_offtopic composition', function (): void {
    expect(RefusalCopy::for(null))->toBe(RefusalCopy::for(RejectCode::OtherOfftopic));
});

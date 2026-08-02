<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Enums\RejectCode;

it('exposes every Phase A taxonomy code', function (): void {
    $values = array_map(
        static fn (RejectCode $code): string => $code->value,
        RejectCode::cases(),
    );

    expect($values)->toEqualCanonicalizing([
        'general_knowledge',
        'weather',
        'politics',
        'finance_crypto',
        'programming',
        'entertainment',
        'legal',
        'unapproved_medical',
        'mutation',
        'jailbreak',
        'other_offtopic',
    ]);
});

it('parses router values case-insensitively', function (): void {
    expect(RejectCode::tryFromRouterValue('Weather'))->toBe(RejectCode::Weather)
        ->and(RejectCode::tryFromRouterValue('unapproved_medical'))->toBe(RejectCode::UnapprovedMedical)
        ->and(RejectCode::tryFromRouterValue('MUTATION'))->toBe(RejectCode::Mutation);
});

it('returns null for unknown router values', function (): void {
    expect(RejectCode::tryFromRouterValue('not_a_real_code'))->toBeNull()
        ->and(RejectCode::tryFromRouterValue(''))->toBeNull();
});

it('provides human-readable labels', function (): void {
    expect(RejectCode::Jailbreak->label())->toBe('Jailbreak')
        ->and(RejectCode::OtherOfftopic->label())->toBe('Other off-topic');
});

<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;

it('lists case and session counts as therapist-facing reasons', function (): void {
    $counts = new RelationshipClinicalDataCounts(cases: 2, sessions: 5);

    expect($counts->toReasonItems())->toBe([
        'You have 2 cases',
        'You have 5 sessions',
    ])->and($counts->toBlockingMessage())->toContain('2 cases')
        ->and($counts->toBlockingMessage())->toContain('5 sessions');
});

it('uses singular labels for one case and one session', function (): void {
    $counts = new RelationshipClinicalDataCounts(cases: 1, sessions: 1);

    expect($counts->toReasonItems())->toBe([
        'You have 1 case',
        'You have 1 session',
    ]);
});

it('includes an active portal account in the reason list', function (): void {
    $counts = new RelationshipClinicalDataCounts(
        cases: 1,
        sessions: 0,
        hasClaimedAccount: true,
    );

    expect($counts->toReasonItems())->toBe([
        'You have 1 case',
        'They have an active portal account',
    ]);
});

<?php

declare(strict_types=1);

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Users\Models\User;

it('approves the first file of a person', function (): void {
    $claimed = (new User)->forceFill(['account_claimed_at' => now()]);

    expect(PatientReportsAccessStatus::initialFor(true, $claimed))->toBe(PatientReportsAccessStatus::Approved);
});

it('asks a claimed account to approve another therapist', function (): void {
    $claimed = (new User)->forceFill(['account_claimed_at' => now()]);

    expect(PatientReportsAccessStatus::initialFor(false, $claimed))->toBe(PatientReportsAccessStatus::Pending);
});

it('does not apply to an unclaimed account with an earlier file', function (): void {
    $unclaimed = (new User)->forceFill(['account_claimed_at' => null]);

    expect(PatientReportsAccessStatus::initialFor(false, $unclaimed))->toBe(PatientReportsAccessStatus::NotApplicable);
});

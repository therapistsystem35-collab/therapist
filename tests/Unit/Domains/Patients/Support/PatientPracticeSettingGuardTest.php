<?php

declare(strict_types=1);

use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;

it('accepts clinic only, private only, or both', function (bool $clinic, bool $private): void {
    expect(PatientPracticeSettingGuard::hasAny($clinic, $private))->toBeTrue();

    PatientPracticeSettingGuard::assertAtLeastOne($clinic, $private);
})->with([
    'clinic only' => [true, false],
    'private only' => [false, true],
    'both' => [true, true],
]);

it('rejects when both practice settings are false', function (): void {
    expect(PatientPracticeSettingGuard::hasAny(false, false))->toBeFalse();

    expect(fn () => PatientPracticeSettingGuard::assertAtLeastOne(false, false))
        ->toThrow(PatientPracticeSettingRequiredException::class, PatientPracticeSettingGuard::requiredMessage());
});

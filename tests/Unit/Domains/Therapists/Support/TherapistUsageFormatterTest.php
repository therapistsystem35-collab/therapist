<?php

declare(strict_types=1);

use App\Domains\Therapists\Support\TherapistUsageFormatter;

it('formats unlimited patient and storage limits when max is -1', function (): void {
    $patients = TherapistUsageFormatter::formatPatientsMetric(12, -1);
    $storage = TherapistUsageFormatter::formatStorageMetric(1024 * 1024, -1);

    expect($patients['is_unlimited'])->toBeTrue()
        ->and($patients['summary_label'])->toBe('12 / Unlimited')
        ->and($patients['percent'])->toBeNull()
        ->and($storage['is_unlimited'])->toBeTrue()
        ->and($storage['summary_label'])->toBe('1.0 MB / Unlimited')
        ->and($storage['percent'])->toBeNull();
});

it('calculates patient and storage usage percentages from profile limits', function (): void {
    $patients = TherapistUsageFormatter::formatPatientsMetric(25, 100);
    $storage = TherapistUsageFormatter::formatStorageMetric(512 * 1024 * 1024, 1024);

    expect($patients['percent'])->toBe(25.0)
        ->and($patients['summary_label'])->toBe('25 / 100')
        ->and($storage['percent'])->toBe(50.0)
        ->and($storage['summary_label'])->toBe('512.0 MB / 1.0 GB');
});

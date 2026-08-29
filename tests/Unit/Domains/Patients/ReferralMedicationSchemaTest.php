<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\Schema;

it('adds referral_medication to patients without touching medication_history schema', function (): void {
    expect(Schema::getColumnListing('patients'))->toContain('referral_medication')
        ->and(Schema::getColumnListing('medication_history'))->not->toContain('referral_medication');
});

it('allows setting referral_medication without disturbing legacy referral fields', function (): void {
    $patient = Patient::factory()->create([
        'reffered_by' => 'Dr. Legacy',
        'note' => 'Legacy complaint',
        'pmh' => 'Legacy PMH',
        'general_health_status' => 'Legacy GHS',
    ]);

    $patient->update([
        'referral_medication' => 'Legacy referral medication',
    ]);

    $fresh = $patient->fresh();

    expect($fresh->referral_medication)->toBe('Legacy referral medication')
        ->and($fresh->reffered_by)->toBe('Dr. Legacy')
        ->and($fresh->note)->toBe('Legacy complaint')
        ->and($fresh->pmh)->toBe('Legacy PMH')
        ->and($fresh->general_health_status)->toBe('Legacy GHS');
});

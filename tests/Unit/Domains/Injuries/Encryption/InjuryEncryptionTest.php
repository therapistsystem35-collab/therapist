<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;

it('stores diagnose encrypted in the database', function () {
    $plaintext = 'Partial ACL tear';
    $injury = Injury::factory()->create(['diagnose' => $plaintext]);

    expect($injury->fresh()->diagnose)->toBe($plaintext);

    assertRawColumnEncrypted('injuries', (int) $injury->id, 'diagnose', $plaintext);
});

it('stores notes encrypted in the database', function () {
    $plaintext = 'Patient reports stiffness in the morning';
    $injury = Injury::factory()->create(['notes' => $plaintext]);

    expect($injury->fresh()->notes)->toBe($plaintext);

    assertRawColumnEncrypted('injuries', (int) $injury->id, 'notes', $plaintext);
});

it('stores cause encrypted in the database', function () {
    $plaintext = 'Slipped on wet floor';
    $injury = Injury::factory()->create(['cause' => $plaintext]);

    expect($injury->fresh()->cause)->toBe($plaintext);

    assertRawColumnEncrypted('injuries', (int) $injury->id, 'cause', $plaintext);
});

it('stores discharge_summary encrypted in the database', function () {
    $plaintext = 'Patient discharged with full range of motion restored.';
    $injury = Injury::factory()->create(['discharge_summary' => $plaintext]);

    expect($injury->fresh()->discharge_summary)->toBe($plaintext);

    assertRawColumnEncrypted('injuries', (int) $injury->id, 'discharge_summary', $plaintext);
});

it('stores per-case referral detail columns encrypted in the database', function (string $column, string $plaintext) {
    $injury = Injury::factory()->create([$column => $plaintext]);

    expect($injury->fresh()->{$column})->toBe($plaintext);

    assertRawColumnEncrypted('injuries', (int) $injury->id, $column, $plaintext);
})->with([
    'referral_diagnosis' => ['referral_diagnosis', 'Suspected rotator cuff tendinopathy'],
    'family_history' => ['family_history', 'Mother with rheumatoid arthritis'],
    'referral_medication' => ['referral_medication', 'Ibuprofen 400 mg as needed'],
]);

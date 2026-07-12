<?php

declare(strict_types=1);

use App\Console\Commands\EncryptExistingPatientData;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use Illuminate\Support\Facades\DB;

it('stores inspection, palpation, and functional_limitations encrypted in the database', function (): void {
    $values = [
        'inspection' => 'Visible swelling over lateral malleolus',
        'palpation' => 'Tenderness at ATFL insertion',
        'functional_limitations' => 'Unable to bear full weight on left side',
    ];

    $assessment = InjuryPhysicalAssessment::factory()->create($values);
    $assessment = $assessment->fresh();

    foreach ($values as $field => $plaintext) {
        expect($assessment->{$field})->toBe($plaintext);
        assertRawColumnEncrypted('injury_physical_assessments', (int) $assessment->id, $field, $plaintext);
    }
});

it('stores medications_for_problem encrypted in the database', function (): void {
    $plaintext = 'Ibuprofen 400mg PRN for pain';
    $assessment = InjuryPhysicalAssessment::factory()->create(['medications_for_problem' => $plaintext]);

    expect($assessment->fresh()->medications_for_problem)->toBe($plaintext);

    assertRawColumnEncrypted('injury_physical_assessments', (int) $assessment->id, 'medications_for_problem', $plaintext);
});

it('stores sensory_motor_reflexes and ergo_gait encrypted in the database', function (): void {
    $values = [
        'sensory_motor_reflexes' => 'DTRs intact bilaterally, no sensory deficit',
        'ergo_gait' => 'Antalgic gait with reduced stride length',
    ];

    $assessment = InjuryPhysicalAssessment::factory()->create($values);
    $assessment = $assessment->fresh();

    foreach ($values as $field => $plaintext) {
        expect($assessment->{$field})->toBe($plaintext);
        assertRawColumnEncrypted('injury_physical_assessments', (int) $assessment->id, $field, $plaintext);
    }
});

it('leaves pain_level and structured json fields as plaintext', function (): void {
    $romData = ['knee' => ['left' => 60, 'right' => 130]];
    $strengthData = ['quadricep' => ['left' => 3, 'right' => 5]];

    $assessment = InjuryPhysicalAssessment::factory()->create([
        'pain_level' => 6,
        'rom_data' => $romData,
        'strength_data' => $strengthData,
    ]);

    expect($assessment->fresh()->pain_level)->toBe(6)
        ->and($assessment->fresh()->rom_data)->toBe($romData)
        ->and($assessment->fresh()->strength_data)->toBe($strengthData);

    $raw = DB::table('injury_physical_assessments')->where('id', $assessment->id)->first();

    expect($raw->pain_level)->toBe(6)
        ->and(json_decode((string) $raw->rom_data, true))->toBe($romData)
        ->and(json_decode((string) $raw->strength_data, true))->toBe($strengthData);
});

it('encrypts existing plaintext physical assessment fields without double-encrypting', function (): void {
    $assessment = InjuryPhysicalAssessment::factory()->create();
    $assessmentId = (int) $assessment->id;

    $plaintext = [
        'inspection' => 'Ecchymosis over medial knee',
        'palpation' => 'Tenderness along MCL',
        'functional_limitations' => 'Difficulty descending stairs',
        'medications_for_problem' => 'Naproxen 250mg twice daily',
        'sensory_motor_reflexes' => 'Patellar reflex diminished on left',
        'ergo_gait' => 'Uses single-point cane on stairs',
    ];

    DB::table('injury_physical_assessments')->where('id', $assessmentId)->update($plaintext);

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    $fresh = InjuryPhysicalAssessment::query()->findOrFail($assessmentId);

    foreach ($plaintext as $field => $value) {
        expect($fresh->{$field})->toBe($value);
        assertRawColumnEncrypted('injury_physical_assessments', $assessmentId, $field, $value);
    }

    $alreadyEncryptedRaw = DB::table('injury_physical_assessments')
        ->where('id', $assessmentId)
        ->value('medications_for_problem');

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(InjuryPhysicalAssessment::query()->findOrFail($assessmentId)->medications_for_problem)
        ->toBe($plaintext['medications_for_problem'])
        ->and(DB::table('injury_physical_assessments')->where('id', $assessmentId)->value('medications_for_problem'))
        ->toBe($alreadyEncryptedRaw);
});

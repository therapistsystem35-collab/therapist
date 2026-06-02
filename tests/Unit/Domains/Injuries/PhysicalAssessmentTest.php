<?php

declare(strict_types=1);

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Interface\Repositories\IPhysicalAssessmentRepository;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('saves impairments as json array', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create();

    $data = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: ['Gait & balance', 'Joint mobility'],
        inspection: null,
        palpation: null,
        romData: null,
        strengthData: null,
        painLevel: null,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    $result = app(IPhysicalAssessmentRepository::class)->upsert($data);

    expect($result->impairments)->toBe(['Gait & balance', 'Joint mobility']);
    $raw = DB::table('injury_physical_assessments')->where('id', $result->id)->value('impairments');
    expect($raw)->toBeString();
});

it('saves inspection and palpation encrypted', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create();

    $data = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: null,
        inspection: 'Swelling noted on left knee',
        palpation: 'Tenderness at medial joint line',
        romData: null,
        strengthData: null,
        painLevel: null,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    $result = app(IPhysicalAssessmentRepository::class)->upsert($data);

    expect($result->fresh()->inspection)->toBe('Swelling noted on left knee')
        ->and($result->fresh()->palpation)->toBe('Tenderness at medial joint line');

    assertRawColumnEncrypted(
        'injury_physical_assessments',
        $result->id,
        'inspection',
        'Swelling noted on left knee',
    );
});

it('saves rom and strength data as json', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create();

    $romData = ['knee' => ['left' => 60, 'right' => 130]];
    $strengthData = ['quadricep' => ['left' => 3, 'right' => 5]];

    $data = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: null,
        inspection: null,
        palpation: null,
        romData: $romData,
        strengthData: $strengthData,
        painLevel: null,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    $result = app(IPhysicalAssessmentRepository::class)->upsert($data);

    expect($result->fresh()->rom_data)->toBe($romData)
        ->and($result->fresh()->strength_data)->toBe($strengthData);
});

it('saves pain level between 0 and 10', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create();

    $data = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: null,
        inspection: null,
        palpation: null,
        romData: null,
        strengthData: null,
        painLevel: 7,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    $result = app(IPhysicalAssessmentRepository::class)->upsert($data);

    expect($result->fresh()->pain_level)->toBe(7);
});

it('isFilled returns false when all fields are null', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create([
        'impairments' => null,
        'inspection' => null,
        'palpation' => null,
        'rom_data' => null,
        'strength_data' => null,
        'pain_level' => null,
    ]);

    expect($assessment->isFilled())->toBeFalse();
});

it('isFilled returns true when any field has data', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create([
        'pain_level' => 5,
    ]);

    expect($assessment->isFilled())->toBeTrue();
});

it('upserts instead of creating duplicate for same injury', function () {
    $assessment = InjuryPhysicalAssessment::factory()->create();

    $data1 = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: ['Wound'],
        inspection: null,
        palpation: null,
        romData: null,
        strengthData: null,
        painLevel: null,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    $data2 = new UpdatePhysicalAssessmentData(
        injuryId: $assessment->injury_id,
        impairments: ['Wound', 'Posture'],
        inspection: null,
        palpation: null,
        romData: null,
        strengthData: null,
        painLevel: null,
        medicationsForProblem: null,
        functionalLimitations: null,
        sensoryMotorReflexes: null,
        ergoGait: null,
    );

    app(IPhysicalAssessmentRepository::class)->upsert($data1);
    app(IPhysicalAssessmentRepository::class)->upsert($data2);

    $count = InjuryPhysicalAssessment::query()->where('injury_id', $assessment->injury_id)->count();
    expect($count)->toBe(1);

    $final = InjuryPhysicalAssessment::query()->where('injury_id', $assessment->injury_id)->first();
    expect($final?->impairments)->toBe(['Wound', 'Posture']);
});

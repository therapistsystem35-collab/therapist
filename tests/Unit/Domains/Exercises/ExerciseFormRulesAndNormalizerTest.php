<?php

declare(strict_types=1);

use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use Illuminate\Support\Facades\Validator;

it('exposes admin payload rules with is_default and optional difficulty', function (): void {
    $rules = ExerciseFormRules::adminPayloadRules();

    expect($rules)->toHaveKeys(['name', 'is_default', 'difficulety_klevel', 'body_area'])
        ->and($rules['is_default'])->toContain('required')
        ->and($rules)->not->toHaveKey('creater_type');

    $validator = Validator::make([
        'name' => 'Squat',
        'is_active' => true,
        'is_default' => true,
        'difficulety_klevel' => null,
        'body_area' => 'custom-free-text-area',
    ], $rules);

    expect($validator->passes())->toBeTrue();
});

it('requires difficulty and enum body_area for physio payload rules', function (): void {
    $rules = ExerciseFormRules::physioPayloadRules();

    expect($rules)->not->toHaveKey('is_default');

    $missingDifficulty = Validator::make([
        'name' => 'Squat',
        'is_active' => true,
        'body_area' => 'Not specified',
        'target_munscle' => 'Not specified',
    ], $rules);

    expect($missingDifficulty->fails())->toBeTrue()
        ->and($missingDifficulty->errors()->has('difficulety_klevel'))->toBeTrue();

    $invalidBody = Validator::make([
        'name' => 'Squat',
        'is_active' => true,
        'difficulety_klevel' => 'Not specified',
        'body_area' => 'not-a-real-area',
        'target_munscle' => 'Not specified',
    ], $rules);

    expect($invalidBody->fails())->toBeTrue()
        ->and($invalidBody->errors()->has('body_area'))->toBeTrue();
});

it('prefixes rules for Livewire nested state', function (): void {
    $prefixed = ExerciseFormRules::withPrefix(ExerciseFormRules::physioPayloadRules(), 'createData');

    expect($prefixed)->toHaveKey('createData.name')
        ->and($prefixed)->not->toHaveKey('name');
});

it('normalizes admin payloads by mapping Not specified to null', function (): void {
    $normalized = ExercisePayloadNormalizer::normalize([
        'name' => '  Squat  ',
        'desc' => '  ',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'is_active' => '1',
        'is_default' => '0',
    ], mapChoicesToNull: true);

    expect($normalized['name'])->toBe('Squat')
        ->and($normalized['desc'])->toBeNull()
        ->and($normalized['target_munscle'])->toBeNull()
        ->and($normalized['body_area'])->toBeNull()
        ->and($normalized['is_active'])->toBeTrue()
        ->and($normalized['is_default'])->toBeFalse();
});

it('keeps Not specified through physio normalize for enum validation', function (): void {
    $normalized = ExercisePayloadNormalizer::normalize([
        'name' => 'Squat',
        'desc' => '',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'is_active' => true,
    ], mapChoicesToNull: false);

    expect($normalized['desc'])->toBeNull()
        ->and($normalized['body_area'])->toBe('Not specified')
        ->and($normalized['difficulety_klevel'])->toBe('Not specified');
});

it('maps validated payload into create and update DTOs', function (): void {
    $validated = [
        'name' => '  Bridge  ',
        'desc' => '  notes  ',
        'instructions' => null,
        'target_munscle' => 'Not specified',
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'video_url' => null,
        'is_active' => true,
    ];

    $create = ExercisePayloadNormalizer::toCreateData($validated, userId: 42, isDefault: false);

    expect($create->name)->toBe('Bridge')
        ->and($create->desc)->toBe('notes')
        ->and($create->targetMuscle)->toBeNull()
        ->and($create->bodyArea)->toBe('shoulder')
        ->and($create->difficultyLevel)->toBeNull()
        ->and($create->equipmentNeeded)->toBeNull()
        ->and($create->userId)->toBe(42)
        ->and($create->isDefault)->toBeFalse();

    $update = ExercisePayloadNormalizer::toUpdateData($validated, id: 9, userId: 42, isDefault: false);

    expect($update->id)->toBe(9)
        ->and($update->name)->toBe('Bridge')
        ->and($update->targetMuscle)->toBeNull();
});

it('exposes shared form limits for views', function (): void {
    $limits = ExerciseFormRules::limitsForView();

    expect($limits['nameMax'])->toBe(255)
        ->and($limits['notSpecified'])->toBe('Not specified')
        ->and($limits['videoUrlMax'])->toBe(2048);
});


it('marks only the keys present in the payload as provided on update', function (): void {
    $partial = ExercisePayloadNormalizer::toUpdateData(['desc' => 'x'], id: 1, userId: 1, isDefault: false);

    expect($partial->provided)->toBe(['desc'])
        ->and($partial->provides('video_url'))->toBeFalse();

    $cleared = ExercisePayloadNormalizer::toUpdateData(['video_url' => null, 'desc' => ''], id: 1, userId: 1, isDefault: false);

    expect($cleared->provides('video_url'))->toBeTrue()
        ->and($cleared->videoUrl)->toBeNull()
        ->and($cleared->provides('desc'))->toBeTrue();
});

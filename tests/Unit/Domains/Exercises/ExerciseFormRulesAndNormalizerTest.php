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

it('keeps difficulty optional and body_area enum-bound for physio payload rules', function (): void {
    $rules = ExerciseFormRules::physioPayloadRules();

    expect($rules)->not->toHaveKey('is_default');

    $missingDifficulty = Validator::make([
        'name' => 'Squat',
        'is_active' => true,
        'body_area' => 'Not specified',
        'target_munscle' => 'Not specified',
    ], $rules);

    expect($missingDifficulty->fails())->toBeFalse();

    $nullDifficulty = Validator::make([
        'name' => 'Squat',
        'is_active' => true,
        'difficulety_klevel' => null,
    ], $rules);

    expect($nullDifficulty->fails())->toBeFalse();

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


it('shares one rule set between admin and physio apart from is_default and free-text body_area', function (): void {
    $physio = ExerciseFormRules::physioPayloadRules();
    $admin = ExerciseFormRules::adminPayloadRules();

    expect(array_keys($admin))->toBe([...array_keys($physio), 'is_default']);

    foreach (array_keys($physio) as $field) {
        if ($field === 'body_area') {
            continue;
        }

        expect(serialize($admin[$field]))->toBe(serialize($physio[$field]), $field);
    }

    $freeText = Validator::make(['name' => 'X', 'is_active' => true, 'is_default' => true, 'body_area' => 'thoracic'], $admin);
    expect($freeText->fails())->toBeFalse();
});

it('accepts a stored off-catalog choice only when it equals the stored value, for both panels', function (string $panel): void {
    $rules = static fn (array $stored): array => $panel === 'admin'
        ? ExerciseFormRules::adminPayloadRules($stored)
        : ExerciseFormRules::physioPayloadRules($stored);
    $base = ['name' => 'X', 'is_active' => true, 'is_default' => true];

    $same = Validator::make([...$base, 'target_munscle' => 'shoulders'], $rules(['target_munscle' => 'shoulders']));
    $other = Validator::make([...$base, 'target_munscle' => 'elbows-ish'], $rules(['target_munscle' => 'shoulders']));
    $noStored = Validator::make([...$base, 'target_munscle' => 'shoulders'], $rules([]));

    expect($same->fails())->toBeFalse()
        ->and($other->fails())->toBeTrue()
        ->and($noStored->fails())->toBeTrue();
})->with(['physio', 'admin']);

it('validates the video url the same way in the form rules and the field guard', function (string $url, bool $valid): void {
    $viaRules = ! Validator::make(['name' => 'X', 'is_active' => true, 'video_url' => $url], ExerciseFormRules::physioPayloadRules())->fails();

    $viaGuard = true;
    try {
        \App\Domains\Exercises\Support\ExerciseFieldGuard::assertValid('X', null, null, $url);
    } catch (\App\Domains\Exercises\Exceptions\InvalidExerciseDataException) {
        $viaGuard = false;
    }

    expect($viaRules)->toBe($valid)->and($viaGuard)->toBe($valid);
})->with([
    'https' => ['https://example.com/v?x=1', true],
    'http' => ['http://example.com/v', true],
    'not a url' => ['not a url', false],
    'javascript scheme' => ['javascript:alert(1)', false],
    'ftp scheme' => ['ftp://example.com/v', false],
    'too long' => ['https://example.com/'.str_repeat('a', 2100), false],
]);

it('guards the same field limits as the form rules', function (string $field, int $over): void {
    $args = ['name' => 'X', 'targetMuscle' => null, 'difficultyLevel' => null];
    $args[$field] = str_repeat('a', $over);

    expect(fn () => \App\Domains\Exercises\Support\ExerciseFieldGuard::assertValid(...$args))
        ->toThrow(\App\Domains\Exercises\Exceptions\InvalidExerciseDataException::class);
})->with([
    'name' => ['name', ExerciseFormRules::NAME_MAX + 1],
    'desc' => ['desc', ExerciseFormRules::DESC_MAX + 1],
    'instructions' => ['instructions', ExerciseFormRules::INSTRUCTIONS_MAX + 1],
    'bodyArea' => ['bodyArea', ExerciseFormRules::BODY_AREA_MAX + 1],
    'equipmentNeeded' => ['equipmentNeeded', ExerciseFormRules::EQUIPMENT_MAX + 1],
]);

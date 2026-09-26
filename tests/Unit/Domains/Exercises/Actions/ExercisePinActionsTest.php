<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\PinExerciseAction;
use App\Domains\Exercises\Actions\UnpinExerciseAction;
use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\Exceptions\ExercisePinLimitExceededException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExercisePin;
use App\Domains\Exercises\Support\ExercisePinOrder;
use Illuminate\Auth\Access\AuthorizationException;

function makeOwnExercise(int $therapistUserId, string $name, bool $isActive = true): Exercise
{
    return Exercise::query()->create([
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapistUserId,
        'is_active' => $isActive,
        'is_default' => false,
    ]);
}

it('pins an owned custom exercise', function (): void {
    $therapist = makeTherapistProfile();
    $exercise = makeOwnExercise((int) $therapist->user_id, 'Pin Me');

    $pin = app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $exercise->getKey(),
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($pin->exercise_id)->toBe((int) $exercise->getKey())
        ->and($pin->therapist_user_id)->toBe((int) $therapist->user_id)
        ->and(ExercisePinOrder::isPinned((int) $therapist->user_id, (int) $exercise->getKey()))->toBeTrue();
});

it('unpins an owned custom exercise', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $exercise = makeOwnExercise($therapistUserId, 'Unpin Me');

    app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $exercise->getKey(),
        therapistUserId: $therapistUserId,
    ));

    app(UnpinExerciseAction::class)->execute(new UnpinExerciseData(
        exerciseId: (int) $exercise->getKey(),
        therapistUserId: $therapistUserId,
    ));

    expect(ExercisePinOrder::isPinned($therapistUserId, (int) $exercise->getKey()))->toBeFalse()
        ->and(ExercisePinOrder::countForTherapist($therapistUserId))->toBe(0);
});

it('rejects pinning a default library exercise', function (): void {
    $therapist = makeTherapistProfile();

    $default = Exercise::query()->create([
        'name' => 'Default Stock',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    expect(fn () => app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $default->getKey(),
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(AuthorizationException::class);
});

it('rejects pinning another therapist custom exercise', function (): void {
    $therapist = makeTherapistProfile();
    $other = makeTherapistProfile();
    $foreign = makeOwnExercise((int) $other->user_id, 'Foreign Custom');

    expect(fn () => app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $foreign->getKey(),
        therapistUserId: (int) $therapist->user_id,
    )))->toThrow(AuthorizationException::class);
});

it('rejects pinning beyond the max of 15', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    for ($i = 1; $i <= ExercisePinOrder::MAX_PINNED; $i++) {
        $exercise = makeOwnExercise($therapistUserId, "Pinned {$i}");
        app(PinExerciseAction::class)->execute(new PinExerciseData(
            exerciseId: (int) $exercise->getKey(),
            therapistUserId: $therapistUserId,
        ));
    }

    $extra = makeOwnExercise($therapistUserId, 'One Too Many');

    expect(fn () => app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $extra->getKey(),
        therapistUserId: $therapistUserId,
    )))->toThrow(ExercisePinLimitExceededException::class)
        ->and(ExercisePinOrder::countForTherapist($therapistUserId))->toBe(ExercisePinOrder::MAX_PINNED);
});

it('allows inactive owned exercises to stay pinned', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $exercise = makeOwnExercise($therapistUserId, 'Inactive Keep Pin', isActive: false);

    app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $exercise->getKey(),
        therapistUserId: $therapistUserId,
    ));

    expect(ExercisePinOrder::isPinned($therapistUserId, (int) $exercise->getKey()))->toBeTrue();
});

it('cascades pin rows when an exercise is deleted', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $exercise = makeOwnExercise($therapistUserId, 'Delete Cascades Pin');

    app(PinExerciseAction::class)->execute(new PinExerciseData(
        exerciseId: (int) $exercise->getKey(),
        therapistUserId: $therapistUserId,
    ));

    expect(TherapistExercisePin::query()->where('exercise_id', $exercise->getKey())->exists())->toBeTrue();

    app(DeleteExerciseAction::class)->execute((int) $exercise->getKey());

    expect(Exercise::query()->find($exercise->getKey()))->toBeNull()
        ->and(TherapistExercisePin::query()->where('exercise_id', $exercise->getKey())->exists())->toBeFalse();
});

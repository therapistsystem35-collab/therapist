<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\SetDefaultLibraryModeAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForFilterAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForManyAction;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExerciseVisibility;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

function visibilityExercise(string $name, bool $isDefault, bool $isActive = true, ?int $ownerUserId = null, ?string $bodyArea = null): Exercise
{
    return Exercise::query()->create([
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => $bodyArea,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $ownerUserId,
        'is_default' => $isDefault,
        'is_active' => $isActive,
    ]);
}

/**
 * Names the therapist sees as effectively active in the library.
 *
 * @return list<string>
 */
function visibilityActiveNames(int $therapistUserId): array
{
    return app(ExerciseRepository::class)
        ->paginateForPhysioTherapist($therapistUserId, new ExerciseLibraryQueryData(perPage: 100, activeStatus: 'active'))
        ->getCollection()
        ->pluck('name')
        ->sort()
        ->values()
        ->all();
}

function visibilitySetMode(int $therapistUserId, bool $enabled): bool
{
    return app(SetDefaultLibraryModeAction::class)->execute(new SetDefaultLibraryModeData($therapistUserId, $enabled));
}

function visibilitySet(int $therapistUserId, Exercise $exercise, bool $isActive): void
{
    app(SetExerciseVisibilityAction::class)->execute(new SetExerciseVisibilityData($therapistUserId, (int) $exercise->id, $isActive));
}

it('resolves custom is_active, then the override, then the library mode', function (): void {
    $therapist = makeTherapistProfile();
    $tid = (int) $therapist->user_id;

    visibilityExercise('Custom Active', isDefault: false, ownerUserId: $tid);
    visibilityExercise('Custom Inactive', isDefault: false, isActive: false, ownerUserId: $tid);
    $overriddenOff = visibilityExercise('Default Override Off', isDefault: true);
    $overriddenOn = visibilityExercise('Default Override On', isDefault: true);
    visibilityExercise('Default No Override', isDefault: true);

    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $tid, 'exercise_id' => $overriddenOff->id, 'is_visible' => false]);
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $tid, 'exercise_id' => $overriddenOn->id, 'is_visible' => true]);

    // Mode on: override wins where present, mode applies elsewhere.
    expect(visibilityActiveNames($tid))->toBe(['Custom Active', 'Default No Override', 'Default Override On']);

    // Mode off: override still wins; defaults without an override follow the mode;
    // custom exercises are unaffected by the mode.
    visibilitySetMode($tid, false);
    expect(visibilityActiveNames($tid))->toBe(['Custom Active', 'Default Override On']);
});

it('never lets an override resurrect an admin-deactivated default', function (): void {
    $therapist = makeTherapistProfile();
    $tid = (int) $therapist->user_id;
    $adminOff = visibilityExercise('Admin Off', isDefault: true, isActive: false);
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $tid, 'exercise_id' => $adminOff->id, 'is_visible' => true]);

    expect(visibilityActiveNames($tid))->toBe([])
        ->and(app(IExerciseVisibilityService::class)->isAssignable($tid, (int) $adminOff->id))->toBeFalse();

    expect(fn () => visibilitySet($tid, $adminOff, true))->toThrow(AuthorizationException::class);
});

it('scopes visibility per therapist and never leaks between therapists', function (): void {
    $alice = (int) makeTherapistProfile()->user_id;
    $bob = (int) makeTherapistProfile()->user_id;
    $shared = visibilityExercise('Shared Default', isDefault: true);
    visibilityExercise('Other Default', isDefault: true);
    $aliceCustom = visibilityExercise('Alice Custom', isDefault: false, ownerUserId: $alice);

    visibilitySet($alice, $shared, false);
    visibilitySetMode($bob, false);

    expect(visibilityActiveNames($alice))->toBe(['Alice Custom', 'Other Default'])
        ->and(visibilityActiveNames($bob))->toBe([])
        ->and(Exercise::query()->whereKey($shared->id)->value('is_active'))->toBeTrue();

    // Bob cannot toggle or assign Alice's private custom exercise.
    expect(fn () => visibilitySet($bob, $aliceCustom, false))->toThrow(AuthorizationException::class)
        ->and(app(IExerciseVisibilityService::class)->isAssignable($bob, (int) $aliceCustom->id))->toBeFalse()
        ->and(Exercise::query()->whereKey($aliceCustom->id)->value('is_active'))->toBeTrue();
});

it('writes custom is_active but never is_active on a default exercise', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $custom = visibilityExercise('Own Custom', isDefault: false, ownerUserId: $tid);
    $default = visibilityExercise('Stock Default', isDefault: true);

    visibilitySet($tid, $custom, false);
    visibilitySet($tid, $default, false);

    expect((bool) $custom->fresh()->is_active)->toBeFalse()
        ->and((bool) $default->fresh()->is_active)->toBeTrue()
        ->and(TherapistExerciseVisibility::query()->where('exercise_id', $custom->id)->exists())->toBeFalse();
});

it('normalises only the single exercise written, storing exceptions only', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $default = visibilityExercise('Toggle Default', isDefault: true);

    visibilitySet($tid, $default, false);
    expect(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->pluck('is_visible')->all())->toBe([false]);

    // Back to the mode value: the one override is removed, not flipped.
    visibilitySet($tid, $default, true);
    expect(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->count())->toBe(0);
});

it('preserves explicit per-exercise hides across a mode flip off and on', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $hiddenA = visibilityExercise('Hidden A', isDefault: true);
    $hiddenB = visibilityExercise('Hidden B', isDefault: true);
    visibilityExercise('Plain C', isDefault: true);

    visibilitySet($tid, $hiddenA, false);
    visibilitySet($tid, $hiddenB, false);
    $before = TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->orderBy('exercise_id')->get(['exercise_id', 'is_visible'])->toArray();

    expect(visibilitySetMode($tid, false))->toBeTrue();
    expect(visibilityActiveNames($tid))->toBe([]);
    expect(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->orderBy('exercise_id')->get(['exercise_id', 'is_visible'])->toArray())->toBe($before);

    expect(visibilitySetMode($tid, true))->toBeTrue();
    expect(visibilityActiveNames($tid))->toBe(['Plain C'])
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->orderBy('exercise_id')->get(['exercise_id', 'is_visible'])->toArray())->toBe($before);
});

it('turns the whole default library off with one mode flip, not a row per exercise', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $explicitHide = visibilityExercise('Explicit Hide', isDefault: true);
    $explicitShowUnderOff = visibilityExercise('Explicit Show', isDefault: true);
    for ($i = 1; $i <= 30; $i++) {
        visibilityExercise(sprintf('Stock %02d', $i), isDefault: true);
    }
    visibilitySet($tid, $explicitHide, false);
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $tid, 'exercise_id' => $explicitShowUnderOff->id, 'is_visible' => true]);

    $action = app(SetExerciseVisibilityForFilterAction::class);
    $query = new ExerciseLibraryQueryData(activeStatus: 'active');

    $preview = $action->preview($tid, $query, false);
    expect($preview->defaultCount)->toBe(31)
        ->and($preview->customCount)->toBe(0)
        ->and($preview->libraryModeChanged)->toBeTrue();

    DB::enableQueryLog();
    $result = $action->execute(new SetExerciseVisibilityForFilterData($tid, $query, false));
    $inserts = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'insert'))->count();
    DB::disableQueryLog();

    expect($result->defaultCount)->toBe(31)
        ->and($result->libraryModeChanged)->toBeTrue()
        ->and($inserts)->toBe(0)
        ->and(DB::table('therapist_profiles')->where('user_id', $tid)->value('default_library_enabled'))->toBeFalse()
        ->and(visibilityActiveNames($tid))->toBe([]);

    // Only the contradicting override was removed; the explicit hide survives.
    expect(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->pluck('is_visible', 'exercise_id')->all())
        ->toBe([(int) $explicitHide->id => false]);
});

it('deactivates every exercise matching a filter, defaults and own customs, with separate counts', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $other = (int) makeTherapistProfile()->user_id;
    visibilityExercise('Knee Default 1', isDefault: true, bodyArea: 'knee');
    visibilityExercise('Knee Default 2', isDefault: true, bodyArea: 'knee');
    visibilityExercise('Hip Default', isDefault: true, bodyArea: 'hip');
    visibilityExercise('Knee Custom', isDefault: false, ownerUserId: $tid, bodyArea: 'knee');
    $foreign = visibilityExercise('Knee Foreign', isDefault: false, ownerUserId: $other, bodyArea: 'knee');

    $action = app(SetExerciseVisibilityForFilterAction::class);
    $query = new ExerciseLibraryQueryData(bodyArea: 'knee', activeStatus: 'active');

    $preview = $action->preview($tid, $query, false);
    expect([$preview->defaultCount, $preview->customCount, $preview->libraryModeChanged])->toBe([2, 1, false]);

    $result = $action->execute(new SetExerciseVisibilityForFilterData($tid, $query, false));

    expect([$result->defaultCount, $result->customCount])->toBe([2, 1])
        ->and(visibilityActiveNames($tid))->toBe(['Hip Default'])
        ->and(DB::table('therapist_profiles')->where('user_id', $tid)->value('default_library_enabled'))->toBeTrue()
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->count())->toBe(2)
        ->and((bool) $foreign->fresh()->is_active)->toBeTrue()
        ->and(visibilityActiveNames($other))->toContain('Knee Default 1', 'Knee Foreign');

    // Reactivating the same filter removes the two overrides again.
    $action->execute(new SetExerciseVisibilityForFilterData($tid, new ExerciseLibraryQueryData(bodyArea: 'knee', activeStatus: 'inactive'), true));
    expect(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->count())->toBe(0)
        ->and(visibilityActiveNames($tid))->toBe(['Hip Default', 'Knee Custom', 'Knee Default 1', 'Knee Default 2']);
});

it('bulk-sets selected exercises without sweeping agreeing overrides', function (): void {
    $tid = (int) makeTherapistProfile()->user_id;
    $a = visibilityExercise('Sel A', isDefault: true);
    $b = visibilityExercise('Sel B', isDefault: true);
    $untouched = visibilityExercise('Not Selected', isDefault: true);
    visibilitySetMode($tid, false);
    // Redundant under mode off, but it is not selected, so it must survive.
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $tid, 'exercise_id' => $untouched->id, 'is_visible' => false]);

    $many = app(SetExerciseVisibilityForManyAction::class);
    $result = $many->execute(new SetExerciseVisibilityForManyData($tid, [(int) $a->id, (int) $b->id], true));

    expect($result->defaultCount)->toBe(2)
        ->and(visibilityActiveNames($tid))->toBe(['Sel A', 'Sel B'])
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $tid)->where('exercise_id', $untouched->id)->exists())->toBeTrue();
});

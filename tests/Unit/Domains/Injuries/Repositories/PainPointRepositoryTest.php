<?php

declare(strict_types=1);

use App\Domains\Injuries\Interface\Repositories\IPainPointRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\PainPoint;
use Illuminate\Database\QueryException;

it('replaces the full point set for an injury', function () {
    $case = Injury::factory()->create();

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.10,
        'y' => 0.20,
        'severity' => 'mild',
    ]);

    app(IPainPointRepository::class)->replaceForInjury((int) $case->id, [
        ['x' => 0.5, 'y' => 0.5, 'severity' => 'severe'],
        ['x' => 0.3, 'y' => 0.4, 'severity' => 'moderate'],
    ]);

    $points = PainPoint::query()->where('injury_id', $case->id)->orderBy('severity')->get();

    expect($points)->toHaveCount(2)
        ->and($points->pluck('severity')->all())->toBe(['moderate', 'severe']);
});

it('removes previously saved points that are not in the new set', function () {
    $case = Injury::factory()->create();

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.1,
        'y' => 0.1,
        'severity' => 'mild',
    ]);
    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.2,
        'y' => 0.2,
        'severity' => 'moderate',
    ]);

    app(IPainPointRepository::class)->replaceForInjury((int) $case->id, [
        ['x' => 0.9, 'y' => 0.9, 'severity' => 'severe'],
    ]);

    $points = PainPoint::query()->where('injury_id', $case->id)->get();

    expect($points)->toHaveCount(1)
        ->and($points->first()->severity)->toBe('severe')
        ->and((float) $points->first()->x)->toBe(0.9);
});

it('clears all points when given an empty set', function () {
    $case = Injury::factory()->create();

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.1,
        'y' => 0.1,
        'severity' => 'mild',
    ]);

    app(IPainPointRepository::class)->replaceForInjury((int) $case->id, []);

    expect(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(0);
});

it('does not touch another injury\'s points', function () {
    $case = Injury::factory()->create();
    $otherCase = Injury::factory()->create();

    PainPoint::query()->create([
        'injury_id' => $otherCase->id,
        'x' => 0.1,
        'y' => 0.1,
        'severity' => 'mild',
    ]);

    app(IPainPointRepository::class)->replaceForInjury((int) $case->id, [
        ['x' => 0.5, 'y' => 0.5, 'severity' => 'severe'],
    ]);

    expect(PainPoint::query()->where('injury_id', $otherCase->id)->count())->toBe(1);
});

it('rolls back the delete when the insert fails partway through, leaving no mixed state', function () {
    $case = Injury::factory()->create();

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.1,
        'y' => 0.1,
        'severity' => 'mild',
    ]);

    expect(fn () => app(IPainPointRepository::class)->replaceForInjury((int) $case->id, [
        ['x' => 0.5, 'y' => 0.5, 'severity' => 'severe'],
        // Invalid severity value violates the DB enum check constraint,
        // forcing the insert (and therefore the whole transaction) to fail.
        ['x' => 0.5, 'y' => 0.5, 'severity' => 'not-a-real-severity'],
    ]))->toThrow(QueryException::class);

    $points = PainPoint::query()->where('injury_id', $case->id)->get();

    expect($points)->toHaveCount(1)
        ->and($points->first()->severity)->toBe('mild');
});

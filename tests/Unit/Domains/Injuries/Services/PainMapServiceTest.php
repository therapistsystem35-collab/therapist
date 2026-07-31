<?php

declare(strict_types=1);

use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Interface\Services\IPainMapService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\PainPoint;

function painMapCase(array $overrides = []): Injury
{
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    return Injury::factory()->forPatient($patient)->create($overrides);
}

it('saves a valid point set and returns the injury with points loaded', function () {
    $case = painMapCase();

    $injury = app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [
            ['x' => 0.4, 'y' => 0.3, 'severity' => 'mild'],
            ['x' => 0.6, 'y' => 0.7, 'severity' => 'severe'],
        ],
    ));

    expect($injury->painPoints)->toHaveCount(2)
        ->and(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(2);
});

it('replaces the previous point set rather than appending', function () {
    $case = painMapCase();
    $service = app(IPainMapService::class);

    $service->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.1, 'y' => 0.1, 'severity' => 'mild']],
    ));

    $service->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.9, 'y' => 0.9, 'severity' => 'severe']],
    ));

    $points = PainPoint::query()->where('injury_id', $case->id)->get();

    expect($points)->toHaveCount(1)
        ->and($points->first()->severity)->toBe('severe');
});

it('rejects a point count over the maximum', function () {
    $case = painMapCase();

    $points = array_fill(0, 51, ['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']);

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: $points,
    )))->toThrow(PainMapCannotBeSavedException::class);
});

it('accepts exactly the maximum point count', function () {
    $case = painMapCase();

    $points = array_fill(0, 50, ['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']);

    $injury = app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: $points,
    ));

    expect($injury->painPoints)->toHaveCount(50);
});

it('rejects an invalid severity value', function () {
    $case = painMapCase();

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.5, 'y' => 0.5, 'severity' => 'extreme']],
    )))->toThrow(PainMapCannotBeSavedException::class);
});

it('rejects x below 0 and above 1', function () {
    $case = painMapCase();

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => -0.01, 'y' => 0.5, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class);

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 1.01, 'y' => 0.5, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class);
});

it('rejects y below 0 and above 1', function () {
    $case = painMapCase();

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.5, 'y' => -0.01, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class);
});

it('accepts boundary values 0 and 1', function () {
    $case = painMapCase();

    $injury = app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.0, 'y' => 1.0, 'severity' => 'mild']],
    ));

    expect($injury->painPoints)->toHaveCount(1);
});

it('blocks saving when the acting therapist does not own the case', function () {
    $case = painMapCase();
    $otherTherapist = makeTherapistProfile();

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $otherTherapist->user_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class, 'You cannot save a pain map for a case you do not own.');

    expect(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(0);
});

it('blocks saving when the injury does not belong to the given patient', function () {
    $case = painMapCase();
    $otherPatient = makePatient();

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $otherPatient->user_id,
        points: [['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class);
});

it('blocks saving on a closed case', function () {
    $case = painMapCase(['status' => 'closed', 'end_date' => now()]);

    expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $case->therapist_id,
        patientUserId: (int) $case->user_id,
        points: [['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']],
    )))->toThrow(PainMapCannotBeSavedException::class, 'Cannot modify the pain map on a closed case.');

    expect(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(0);
});

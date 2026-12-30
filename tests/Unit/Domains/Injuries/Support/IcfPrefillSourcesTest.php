<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Injuries\Support\IcfPrefillSources;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('lists every filled field under its box, in order, and skips empty ones', function (): void {
    Carbon::setTestNow('2026-12-31 10:00:00');
    $patient = makePatient();
    $patient->user->forceFill(['date_of_birth' => '1962-05-01', 'gender' => 'Female'])->save();
    $patient->forceFill([
        'profession' => 'Teacher',
        'workplace' => '',
        'marital_status' => 'married',
        'nb_children' => 0,
        'educational_level' => 'University',
        'insurance_provider' => null,
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'diagnose' => 'Right total knee replacement',
        'referral_diagnosis' => null,
        'injury_type' => 'Post-surgical',
        'body_area' => 'Knee',
        'cause' => '  ',
        'past_medical_history' => null,
        'chief_complaint' => 'Pain on stairs',
        'activities_personal' => "Can't do stairs",
        'activities_work' => null,
        'activities_leisure' => 'Friday prayers',
        'activities_devices' => 'Walker',
    ]);
    PainPoint::query()->create(['injury_id' => $case->id, 'x' => 0.2, 'y' => 0.4, 'severity' => 'moderate']);
    PainPoint::query()->create(['injury_id' => $case->id, 'x' => 0.3, 'y' => 0.5, 'severity' => 'severe']);
    InjuryLifestyle::query()->create(['injury_id' => $case->id, 'smoking' => 'Ex-smoker']);
    InjuryLifestyle::query()->create(['injury_id' => $case->id, 'smoking' => 'No', 'sleep_quality' => 'Poor']);
    InjuryPsychological::query()->create(['injury_id' => $case->id, 'motivation_level' => 9, 'stress_level' => null]);

    $sources = IcfPrefillSources::forCase($case->fresh());

    expect($sources)->toBe([
        ['key' => 'diagnose', 'box' => 'health_condition', 'value' => 'Right total knee replacement', 'count' => null],
        ['key' => 'injury_type', 'box' => 'health_condition', 'value' => 'Post-surgical', 'count' => null],
        ['key' => 'body_area', 'box' => 'health_condition', 'value' => 'Knee', 'count' => null],
        ['key' => 'chief_complaint', 'box' => 'body', 'value' => 'Pain on stairs', 'count' => null],
        ['key' => 'pain_map', 'box' => 'body', 'value' => 'severe', 'count' => 2],
        ['key' => 'activities_personal', 'box' => 'activities', 'value' => "Can't do stairs", 'count' => null],
        ['key' => 'activities_leisure', 'box' => 'participation', 'value' => 'Friday prayers', 'count' => null],
        ['key' => 'profession', 'box' => 'participation', 'value' => 'Teacher', 'count' => null],
        ['key' => 'activities_devices', 'box' => 'environmental', 'value' => 'Walker', 'count' => null],
        ['key' => 'marital_status', 'box' => 'environmental', 'value' => 'married', 'count' => null],
        ['key' => 'age', 'box' => 'personal', 'value' => '64', 'count' => null],
        ['key' => 'gender', 'box' => 'personal', 'value' => 'female', 'count' => null],
        ['key' => 'educational_level', 'box' => 'personal', 'value' => 'University', 'count' => null],
        ['key' => 'sleep_quality', 'box' => 'personal', 'value' => 'Poor', 'count' => null],
        ['key' => 'smoking', 'box' => 'personal', 'value' => 'No', 'count' => null],
        ['key' => 'motivation_level', 'box' => 'personal', 'value' => '9', 'count' => null],
    ]);
});

it('lists nothing for an empty case', function (): void {
    $patient = makePatient();
    $patient->user->forceFill(['date_of_birth' => null, 'gender' => null])->save();
    $case = Injury::factory()->forPatient($patient)->create([
        'diagnose' => null, 'injury_type' => null, 'body_area' => null, 'cause' => null, 'chief_complaint' => null,
        'activities_personal' => null, 'activities_work' => null, 'activities_leisure' => null, 'activities_devices' => null,
        'referral_diagnosis' => null, 'past_medical_history' => null,
    ]);
    $patient->forceFill(['profession' => null, 'workplace' => null, 'marital_status' => null, 'nb_children' => null, 'educational_level' => null, 'insurance_provider' => null])->save();

    expect(IcfPrefillSources::forCase($case->fresh()))->toBe([]);
});

it('takes the worst pain point severity', function (array $severities, ?string $highest): void {
    $points = array_map(static fn (string $severity): PainPoint => new PainPoint(['severity' => $severity]), $severities);

    expect(IcfPrefillSources::highestSeverity($points))->toBe($highest);
})->with([
    'none' => [[], null],
    'one mild' => [['mild'], 'mild'],
    'mixed' => [['mild', 'Severe ', 'moderate'], 'severe'],
    'unknown only' => [['awful'], null],
]);

it('knows only its own fields', function (): void {
    expect(IcfPrefillSources::known('diagnose'))->toBeTrue()
        ->and(IcfPrefillSources::known('password'))->toBeFalse()
        ->and(IcfPrefillSources::known(null))->toBeFalse();
});

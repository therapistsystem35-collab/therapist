<?php

declare(strict_types=1);

use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\ExerciseDetails;
use App\Filament\Admin\Pages\Exercises;
use App\Filament\Admin\Pages\Therapist\Therapists;
use App\Filament\Admin\Support\AdminScriptRegistry;

uses(Tests\TestCase::class);

it('loads exercise scripts only on exercises and exercise details', function (): void {
    expect(AdminScriptRegistry::needsExerciseScripts(new Exercises))->toBeTrue()
        ->and(AdminScriptRegistry::needsExerciseScripts(new ExerciseDetails))->toBeTrue()
        ->and(AdminScriptRegistry::needsExerciseScripts(new Dashboard))->toBeFalse()
        ->and(AdminScriptRegistry::needsExerciseScripts(new Therapists))->toBeFalse()
        ->and(AdminScriptRegistry::needsExerciseScripts(null))->toBeFalse();
});

it('loads therapist-create script only on the therapists list', function (): void {
    expect(AdminScriptRegistry::needsTherapistCreateScript(new Therapists))->toBeTrue()
        ->and(AdminScriptRegistry::needsTherapistCreateScript(new Exercises))->toBeFalse()
        ->and(AdminScriptRegistry::needsTherapistCreateScript(new Analytics))->toBeFalse()
        ->and(AdminScriptRegistry::needsTherapistCreateScript(null))->toBeFalse();
});

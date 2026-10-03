<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Filament\Admin\Pages\ExerciseDetails;
use App\Filament\Admin\Pages\Exercises;
use App\Filament\Admin\Pages\Therapist\Therapists;

/**
 * Page-scoped Admin JS (pairs with AdminStyleRegistry).
 *
 * Exercise library Alpine entrypoints and therapist-create validation are
 * heavy and unused on most Admin routes — load them only where x-data needs them.
 */
final class AdminScriptRegistry
{
    public static function needsExerciseScripts(mixed $livewire): bool
    {
        if (! is_object($livewire)) {
            return false;
        }

        return match ($livewire::class) {
            Exercises::class,
            ExerciseDetails::class => true,
            default => false,
        };
    }

    public static function needsTherapistCreateScript(mixed $livewire): bool
    {
        if (! is_object($livewire)) {
            return false;
        }

        return $livewire::class === Therapists::class;
    }
}

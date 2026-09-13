<?php

declare(strict_types=1);

use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals;
use Livewire\Component;
use Livewire\Mechanisms\ComponentRegistry;

/**
 * Nested Filament Livewire classes sit outside config('livewire.class_namespace').
 * Snapshot updates look up the kebab alias — missing aliases surface as 419.
 */
it('registers every Filament Livewire component under its snapshot alias', function (): void {
    $registry = app(ComponentRegistry::class);
    $directories = [
        app_path('Filament/Admin/Livewire'),
        app_path('Filament/Physio/Livewire'),
        app_path('Filament/Physio/Patients/Livewire'),
    ];

    $classes = [];

    foreach ($directories as $directory) {
        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
            $relative = str_replace(app_path().DIRECTORY_SEPARATOR, '', $file);
            $class = 'App\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], $relative);

            if (class_exists($class) && is_subclass_of($class, Component::class)) {
                $classes[] = $class;
            }
        }
    }

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        $alias = (string) str($class)
            ->replace(['/', '\\'], '.')
            ->ltrim('.')
            ->explode('.')
            ->map(fn (string $segment): string => (string) str($segment)->kebab())
            ->implode('.');

        expect($registry->getClass($alias))->toBe($class);
    }
});

it('resolves phase-extract modal aliases that previously 419d', function (): void {
    $registry = app(ComponentRegistry::class);

    expect($registry->getClass('app.filament.admin.livewire.admin-therapist-create-modal'))
        ->toBe(AdminTherapistCreateModal::class)
        ->and($registry->getClass('app.filament.physio.livewire.physio-patient-modal'))
        ->toBe(PhysioPatientModal::class)
        ->and($registry->getClass('app.filament.physio.patients.livewire.patient-case-field-modals'))
        ->toBe(PatientCaseFieldModals::class);
});

<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Livewire;

/**
 * Nested Filament Livewire components live outside config('livewire.class_namespace')
 * (App\Livewire), so snapshot names like app.filament... must be aliased or
 * /livewire/update throws ComponentNotFound → disguised 419 Page Expired.
 */
class FilamentLivewireServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerFilamentLivewireComponents();
    }

    /**
     * Alias every App\Filament\...\Livewire\* component under its deterministic
     * Livewire snapshot name. Without this, @livewire(Class::class) renders but
     * the next /livewire/update cannot resolve the kebab name and returns 419.
     */
    private function registerFilamentLivewireComponents(): void
    {
        $directories = [
            app_path('Filament/Admin/Livewire'),
            app_path('Filament/Physio/Livewire'),
            app_path('Filament/Physio/Patients/Livewire'),
        ];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (glob($directory.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
                $class = $this->classFromFilamentLivewireFile($file);

                if ($class === null || ! is_subclass_of($class, Component::class)) {
                    continue;
                }

                Livewire::component($this->livewireAliasFromClass($class), $class);
            }
        }
    }

    private function classFromFilamentLivewireFile(string $file): ?string
    {
        $relative = str_replace(app_path().DIRECTORY_SEPARATOR, '', $file);
        $class = 'App\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], $relative);

        return class_exists($class) ? $class : null;
    }

    private function livewireAliasFromClass(string $class): string
    {
        return (string) str($class)
            ->replace(['/', '\\'], '.')
            ->ltrim('.')
            ->explode('.')
            ->map(fn (string $segment): string => (string) str($segment)->kebab())
            ->implode('.');
    }
}

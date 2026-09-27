<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Blade;

/**
 * Regression: unregistered PhysioPatientModal snapshot name caused
 * ComponentNotFound → LivewireReleaseTokenMismatchException → HTTP 419
 * on Physio Manage Patients (same class of bug as AdminTherapistCreateModal).
 */
it('accepts a nested physio patient modal livewire update', function (): void {
    $this->actingAs(User::factory()->therapist()->create());

    $html = Blade::render(
        '<div>@livewire(\\App\\Filament\\Physio\\Livewire\\PhysioPatientModal::class, key("physio-patient-modal"))</div>'
    );

    preg_match('/wire:snapshot="([^"]+)"/', $html, $match);
    expect($match[1] ?? null)->not->toBeNull();

    $response = $this->postJson('/livewire/update', [
        '_token' => session()->token(),
        'components' => [[
            'snapshot' => html_entity_decode($match[1], ENT_QUOTES),
            'updates' => [],
            'calls' => [],
        ]],
    ]);

    expect($response->status())->toBe(200);
});

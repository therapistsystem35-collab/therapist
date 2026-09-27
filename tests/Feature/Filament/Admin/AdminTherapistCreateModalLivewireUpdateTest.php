<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Blade;

/**
 * Regression: unregistered AdminTherapistCreateModal snapshot name caused
 * ComponentNotFound → LivewireReleaseTokenMismatchException → HTTP 419.
 */
it('accepts a nested admin therapist create modal livewire update', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $html = Blade::render(
        '<div>@livewire(\\App\\Filament\\Admin\\Livewire\\AdminTherapistCreateModal::class, key("admin-therapist-create-modal"))</div>'
    );

    preg_match('/wire:snapshot="([^"]+)"/', $html, $match);
    expect($match[1] ?? null)->not->toBeNull();

    $snapshot = html_entity_decode($match[1], ENT_QUOTES);

    $response = $this->postJson('/livewire/update', [
        '_token' => session()->token(),
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => ['createData.email' => 'nested-modal@example.test'],
            'calls' => [],
        ]],
    ]);

    expect($response->status())->toBe(200);
});

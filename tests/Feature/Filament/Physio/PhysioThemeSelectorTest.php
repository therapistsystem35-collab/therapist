<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\PhysioThemeSelector;
use Livewire\Livewire;

function physioThemeSelectorTherapist(string $theme = 'colored'): User
{
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'panel_theme' => $theme,
    ]);

    return $user;
}

it('mounts the physio theme selector with the therapist preferred theme', function (): void {
    $user = physioThemeSelectorTherapist('white');
    $this->actingAs($user);

    Livewire::test(PhysioThemeSelector::class)
        ->assertSuccessful()
        ->assertSet('currentTheme', 'white')
        ->assertSee('Colored')
        ->assertSee('White')
        ->assertSee('Dark');
});

it('persists panel theme changes through the selector and writes an audit log', function (): void {
    $user = physioThemeSelectorTherapist('colored');
    $this->actingAs($user);

    Livewire::test(PhysioThemeSelector::class)
        ->call('setTheme', 'dark')
        ->assertSet('currentTheme', 'dark');

    $profile = $user->therapistProfile->fresh();
    $audit = AuditLog::query()->latest('id')->first();

    expect($profile?->panel_theme)->toBe('dark')
        ->and($audit)->not->toBeNull()
        ->and($audit?->action)->toBe('therapist.panel_theme_updated')
        ->and($audit?->user_id)->toBe($user->id)
        ->and($audit?->old_values)->toMatchArray(['panel_theme' => 'colored'])
        ->and($audit?->new_values)->toMatchArray(['panel_theme' => 'dark']);
});

it('skips rendering the physio theme selector for non-physio users', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(PhysioThemeSelector::class)
        ->assertSuccessful()
        ->assertDontSee('Colored')
        ->assertDontSee('White')
        ->assertDontSee('Dark');
});

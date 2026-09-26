<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExerciseVisibility;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsExerciseLibraryTab;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Pages\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function visibilityPageTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function visibilityPageExercise(string $name, bool $isDefault, bool $isActive = true, ?int $ownerUserId = null, ?string $bodyArea = null): Exercise
{
    return Exercise::query()->create([
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => $bodyArea,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $ownerUserId,
        'is_default' => $isDefault,
        'is_active' => $isActive,
    ]);
}

it('defaults the physio Status filter to active only and still returns stats', function (): void {
    $user = visibilityPageTherapist();
    $this->actingAs($user);
    visibilityPageExercise('Visible Default', isDefault: true);
    $hidden = visibilityPageExercise('Hidden Default', isDefault: true);
    visibilityPageExercise('Inactive Custom', isDefault: false, isActive: false, ownerUserId: (int) $user->id);
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $user->id, 'exercise_id' => $hidden->id, 'is_visible' => false]);

    $default = $this->getJson(route('physio.api.exercises'))->assertOk();
    expect(collect($default->json('data'))->pluck('name')->all())->toBe(['Visible Default'])
        ->and($default->json('stats.active'))->toBe(1)
        ->and($default->json('stats.total'))->toBe(3)
        ->and($default->json('stats.defaultActive'))->toBe(1)
        ->and($default->json('stats.defaultLibrary'))->toBe(2);

    $inactive = $this->getJson(route('physio.api.exercises', ['active_status' => 'inactive']))->assertOk();
    expect(collect($inactive->json('data'))->pluck('name')->sort()->values()->all())->toBe(['Hidden Default', 'Inactive Custom'])
        ->and(collect($inactive->json('data'))->firstWhere('name', 'Hidden Default')['is_active'])->toBeFalse();

    $all = $this->getJson(route('physio.api.exercises', ['active_status' => 'all']))->assertOk();
    expect($all->json('data'))->toHaveCount(3);

    // Server-rendered seed uses the same default.
    $page = Livewire::test(Exercises::class);
    expect(collect($page->get('libraryRows'))->pluck('name')->all())->toBe(['Visible Default']);
});

it('ships the active-only default on the client and in the Status select', function (): void {
    $js = (string) file_get_contents(public_path('js/filament/filament/exercises.js'));
    $filters = (string) file_get_contents(resource_path('views/filament/physio/pages/partials/exercises-stats-filters.blade.php'));

    expect($js)->toContain("var DEFAULT_ACTIVE_STATUS = 'active';", 'activeStatus: DEFAULT_ACTIVE_STATUS,')
        ->and($js)->not->toContain("activeStatus: 'all'")
        ->and($js)->not->toContain("this.activeStatus = 'all'")
        ->and(strpos($filters, '<option value="active">Active only</option>'))
        ->toBeLessThan(strpos($filters, '<option value="all">Active + inactive</option>'))
        ->and($filters)->toContain('<option value="inactive">Inactive only</option>');
});

it('toggles a default card for this therapist only and never writes the shared row', function (): void {
    $user = visibilityPageTherapist();
    $other = visibilityPageTherapist();
    $this->actingAs($user);
    $default = visibilityPageExercise('Card Default', isDefault: true);
    $foreign = visibilityPageExercise('Foreign Custom', isDefault: false, ownerUserId: (int) $other->id);

    $component = Livewire::test(Exercises::class);

    expect($component->instance()->setExerciseActive((int) $default->id, false))->toMatchArray(['ok' => true])
        ->and((bool) $default->fresh()->is_active)->toBeTrue()
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $user->id)->where('exercise_id', $default->id)->value('is_visible'))->toBeFalse()
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $other->id)->exists())->toBeFalse();

    expect($component->instance()->setExerciseActive((int) $foreign->id, false))->toMatchArray(['ok' => false])
        ->and((bool) $foreign->fresh()->is_active)->toBeTrue();
});

it('previews and applies a bulk deactivate over the whole filtered set, not just loaded cards', function (): void {
    $user = visibilityPageTherapist();
    $this->actingAs($user);
    for ($i = 1; $i <= 60; $i++) {
        visibilityPageExercise(sprintf('Knee %02d', $i), isDefault: true, bodyArea: 'knee');
    }
    visibilityPageExercise('Hip Keep', isDefault: true, bodyArea: 'hip');
    visibilityPageExercise('Knee Mine', isDefault: false, ownerUserId: (int) $user->id, bodyArea: 'knee');

    $component = Livewire::test(Exercises::class);
    // Only the first page of cards is loaded on screen.
    expect(count($component->get('libraryRows')))->toBeLessThan(62);

    $filters = ['body_area' => 'knee'];
    $preview = $component->instance()->previewFilteredExercisesActive($filters, false);
    expect($preview['change'])->toMatchArray(['default_count' => 60, 'custom_count' => 1, 'total' => 61, 'library_mode_changed' => false]);

    $result = $component->instance()->setFilteredExercisesActive($filters, false);
    expect($result['change']['total'])->toBe(61);

    $active = $this->getJson(route('physio.api.exercises'))->json('data');
    expect(collect($active)->pluck('name')->all())->toBe(['Hip Keep'])
        ->and(DB::table('therapist_profiles')->where('user_id', $user->id)->value('default_library_enabled'))->toBeTrue();
});

it('switches the default library from the settings tab without touching overrides', function (): void {
    $user = visibilityPageTherapist();
    $this->actingAs($user);
    $hidden = visibilityPageExercise('Settings Hidden', isDefault: true);
    TherapistExerciseVisibility::query()->create(['therapist_user_id' => $user->id, 'exercise_id' => $hidden->id, 'is_visible' => false]);

    Livewire::test(Settings::class)
        ->assertSee('Exercise library');

    $tab = Livewire::test(PhysioSettingsExerciseLibraryTab::class)
        ->assertSet('defaultLibraryEnabled', true)
        ->assertSee('Use the default exercise library')
        ->set('defaultLibraryEnabled', false)
        ->assertSet('defaultLibraryEnabled', false);

    expect(DB::table('therapist_profiles')->where('user_id', $user->id)->value('default_library_enabled'))->toBeFalse();

    $tab->set('defaultLibraryEnabled', true);

    expect(DB::table('therapist_profiles')->where('user_id', $user->id)->value('default_library_enabled'))->toBeTrue()
        ->and(TherapistExerciseVisibility::query()->where('therapist_user_id', $user->id)->pluck('is_visible')->all())->toBe([false]);
});

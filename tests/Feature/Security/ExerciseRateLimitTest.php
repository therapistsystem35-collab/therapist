<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Exercises as AdminExercises;
use App\Filament\Physio\Pages\Exercises as PhysioExercises;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function exerciseRateLimitKey(int $userId, string $method): string
{
    return "exercise-livewire:{$userId}:{$method}";
}

it('returns 429 when the physio exercise json route exceeds the per-minute limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    for ($i = 0; $i < 60; $i++) {
        $this->getJson(route('physio.api.exercises'))->assertOk();
    }

    $this->getJson(route('physio.api.exercises'))->assertStatus(429);
});

it('allows normal physio exercise json usage within the per-minute limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    foreach (range(1, 5) as $page) {
        $this->getJson(route('physio.api.exercises', ['page' => $page]))->assertOk();
    }
});

it('blocks admin fetchLibraryPage livewire calls after the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $filters = [
        'page' => 1,
        'search' => '',
        'body_area' => '',
        'difficulty' => '',
        'active_filter' => 'all',
        'default_filter' => 'all',
        'append' => false,
    ];

    $component = Livewire::test(AdminExercises::class);
    ExerciseRateLimiter::clearLivewire((int) $admin->id, 'fetchLibraryPage');

    for ($i = 0; $i < 60; $i++) {
        $component->call('fetchLibraryPage', $filters)->assertHasNoErrors();
    }

    $component->call('fetchLibraryPage', $filters)
        ->assertHasErrors(['rate_limit']);
});

it('allows normal admin fetchLibraryPage usage within the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    ExerciseRateLimiter::clearLivewire((int) $admin->id, 'fetchLibraryPage');

    $filters = [
        'page' => 1,
        'search' => '',
        'body_area' => '',
        'difficulty' => '',
        'active_filter' => 'all',
        'default_filter' => 'all',
        'append' => false,
    ];

    $component = Livewire::test(AdminExercises::class);
    ExerciseRateLimiter::clearLivewire((int) $admin->id, 'fetchLibraryPage');

    foreach (range(1, 5) as $page) {
        $component->call('fetchLibraryPage', array_merge($filters, ['page' => $page]))
            ->assertHasNoErrors();
    }
});

it('blocks physio createExercise livewire calls after the per-minute limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    ExerciseRateLimiter::clearLivewire((int) $user->id, 'createExercise');

    $payload = [
        'name' => 'Rate Limited Drill',
        'desc' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'instructions' => null,
        'target_munscle' => 'Not specified',
        'equipment_needed' => null,
        'is_active' => true,
    ];

    $component = Livewire::test(PhysioExercises::class);

    for ($i = 0; $i < 30; $i++) {
        $payload['name'] = "Rate Limited Drill {$i}";
        $component->call('createExercise', $payload)
            ->assertReturned(fn (mixed $result): bool => is_array($result) && ($result['ok'] ?? null) !== false);
    }

    $component->call('createExercise', array_merge($payload, ['name' => 'Blocked Drill']))
        ->assertReturned(fn (mixed $result): bool => is_array($result)
            && ($result['ok'] ?? null) === false
            && str_contains((string) ($result['error'] ?? ''), 'Too many exercise create requests'));
});

it('allows normal physio createExercise usage within the per-minute limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    ExerciseRateLimiter::clearLivewire((int) $user->id, 'createExercise');

    Livewire::test(PhysioExercises::class)
        ->call('createExercise', [
            'name' => 'Normal Usage Drill',
            'desc' => null,
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'equipment_needed' => null,
            'is_active' => true,
        ])
        ->assertReturned(fn (mixed $result): bool => is_array($result) && ($result['ok'] ?? null) === true);
});

afterEach(function (): void {
    RateLimiter::clear('127.0.0.1');
});

<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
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

it('returns 429 when the admin exercise json route exceeds the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    for ($i = 0; $i < 60; $i++) {
        $this->getJson(route('admin.api.exercises'))->assertOk();
    }

    $this->getJson(route('admin.api.exercises'))->assertStatus(429);
});

it('allows normal admin exercise json usage within the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    foreach (range(1, 5) as $page) {
        $this->getJson(route('admin.api.exercises', ['page' => $page]))->assertOk();
    }
});

it('blocks physio create calls after the per-minute limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    ExerciseRateLimiter::clearLivewire((int) $user->id, 'createExercise');

    $payload = [
        'name' => 'Rate Limited Drill',
        'desc' => '',
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'instructions' => '',
        'video_url' => '',
        'target_munscle' => 'Not specified',
        'equipment_needed' => '',
        'is_active' => true,
    ];

    $component = Livewire::test(PhysioExercises::class);

    for ($i = 0; $i < 30; $i++) {
        $component->set('createData', array_merge($payload, ['name' => "Rate Limited Drill {$i}"]))
            ->call('submitCreateExercise');
    }

    expect(Exercise::query()->where('name', 'like', 'Rate Limited Drill %')->count())->toBe(30);

    $component->set('createData', array_merge($payload, ['name' => 'Blocked Drill']))
        ->call('submitCreateExercise')
        ->assertNotDispatched('exercise-created');

    expect(Exercise::query()->where('name', 'Blocked Drill')->exists())->toBeFalse();
});

it('allows normal physio create usage within the per-minute limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    ExerciseRateLimiter::clearLivewire((int) $user->id, 'createExercise');

    Livewire::test(PhysioExercises::class)
        ->set('createData', [
            'name' => 'Normal Usage Drill',
            'desc' => '',
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertDispatched('exercise-created');

    expect(Exercise::query()->where('name', 'Normal Usage Drill')->exists())->toBeTrue();
});

it('blocks physio togglePin livewire calls after the per-minute limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    ExerciseRateLimiter::clearLivewire((int) $user->id, 'togglePin');

    $exercise = \App\Domains\Exercises\Models\Exercise::query()->create([
        'name' => 'Pin Rate Limit Drill',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
        'user_id' => $user->id,
    ]);

    $component = Livewire::test(PhysioExercises::class);

    for ($i = 0; $i < 30; $i++) {
        $component->call('togglePin', (int) $exercise->id);
    }

    $component->call('togglePin', (int) $exercise->id)
        ->assertNotified('Too many pin requests. Please wait a moment and try again.');
});

afterEach(function (): void {
    RateLimiter::clear('127.0.0.1');
});

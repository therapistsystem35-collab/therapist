<?php

declare(strict_types=1);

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

function exerciseApiRateLimit(): int
{
    return max(1, (int) config('theralink.rate_limits.exercises_api_per_minute', 60));
}

it('returns 429 when the physio exercise json route exceeds the per-minute limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    $max = exerciseApiRateLimit();

    for ($i = 0; $i < $max; $i++) {
        $this->getJson(route('physio.api.exercises'))->assertOk();
    }

    $this->getJson(route('physio.api.exercises'))->assertStatus(429);
});

it('allows normal physio exercise json usage within the per-minute limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    $underLimit = max(1, exerciseApiRateLimit() - 1);

    foreach (range(1, min(5, $underLimit)) as $page) {
        $this->getJson(route('physio.api.exercises', ['page' => $page]))->assertOk();
    }
});

it('returns 429 when the admin exercise json route exceeds the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $max = exerciseApiRateLimit();

    for ($i = 0; $i < $max; $i++) {
        $this->getJson(route('admin.api.exercises'))->assertOk();
    }

    $this->getJson(route('admin.api.exercises'))->assertStatus(429);
});

it('allows normal admin exercise json usage within the per-minute limit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $underLimit = max(1, exerciseApiRateLimit() - 1);

    foreach (range(1, min(5, $underLimit)) as $page) {
        $this->getJson(route('admin.api.exercises', ['page' => $page]))->assertOk();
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
    $max = ExerciseRateLimiter::resolveMaxAttempts(30);

    for ($i = 0; $i < $max; $i++) {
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
    $max = ExerciseRateLimiter::resolveMaxAttempts(30);

    for ($i = 0; $i < $max; $i++) {
        $component->call('togglePin', (int) $exercise->id);
    }

    $component->call('togglePin', (int) $exercise->id)
        ->assertNotified('Too many pin requests. Please wait a moment and try again.');
});

afterEach(function (): void {
    RateLimiter::clear('127.0.0.1');
});

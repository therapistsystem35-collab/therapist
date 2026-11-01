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







afterEach(function (): void {
    RateLimiter::clear('127.0.0.1');
});

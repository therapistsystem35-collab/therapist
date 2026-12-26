<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

const EXERCISE_API_TEST_LIMIT = 5;

beforeEach(function (): void {
    config(['theralink.rate_limits.api_per_minute' => EXERCISE_API_TEST_LIMIT]);
});

it('returns 429 when the physio exercise list exceeds the per-minute api limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    for ($i = 0; $i < EXERCISE_API_TEST_LIMIT; $i++) {
        $this->getJson(route('api.physio.exercises.index'))->assertOk();
    }

    $this->getJson(route('api.physio.exercises.index'))->assertStatus(429);
});

it('allows normal physio exercise list usage within the per-minute api limit', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist);

    foreach (range(1, EXERCISE_API_TEST_LIMIT - 1) as $page) {
        $this->getJson(route('api.physio.exercises.index', ['page' => $page]))->assertOk();
    }
});

it('returns 429 when the admin exercise list exceeds the per-minute api limit', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    for ($i = 0; $i < EXERCISE_API_TEST_LIMIT; $i++) {
        $this->getJson(route('api.admin.exercises.index'))->assertOk();
    }

    $this->getJson(route('api.admin.exercises.index'))->assertStatus(429);
});

it('allows normal admin exercise list usage within the per-minute api limit', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    foreach (range(1, EXERCISE_API_TEST_LIMIT - 1) as $page) {
        $this->getJson(route('api.admin.exercises.index', ['page' => $page]))->assertOk();
    }
});

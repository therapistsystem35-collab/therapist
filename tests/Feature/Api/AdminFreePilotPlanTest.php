<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function pilotPlanPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Clinic Pilot',
        'price' => 0,
        'max_patients' => 15,
        'max_storage_gb' => 1,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 14,
        'is_free_trial' => true,
    ], $overrides);
}

it('creates a plan flagged as a free pilot and shows the flag in the edit form', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson('/api/admin/subscription-plans', pilotPlanPayload())->assertCreated();

    $plan = SubscriptionPlan::query()->where('name', 'Clinic Pilot')->sole();
    expect($plan->is_free_trial)->toBeTrue();

    $this->actingAs($admin)->getJson('/api/admin/subscription-plans')
        ->assertOk()
        ->assertJsonPath('data.0.edit.is_free_trial', true);
});

it('refuses a free pilot plan that is not shaped like one', function (array $overrides, string $field): void {
    $this->actingAs(User::factory()->admin()->create())
        ->postJson('/api/admin/subscription-plans', pilotPlanPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'priced' => [['price' => 10], 'price'],
    'no day duration' => [['duration_days' => null, 'has_1_month' => true], 'duration_days'],
    'month billing' => [['has_12_month' => true], 'has_12_month'],
]);

it('keeps the flag when an update leaves it out and clears it when sent false', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Old Pilot', 'price' => 0, 'has_1_month' => false, 'has_12_month' => false, 'duration_days' => 14, 'is_free_trial' => true]);
    $url = '/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id));

    $payload = pilotPlanPayload(['name' => 'Old Pilot']);
    unset($payload['is_free_trial']);
    $this->actingAs($admin)->putJson($url, $payload)->assertOk();
    expect($plan->refresh()->is_free_trial)->toBeTrue();

    $this->actingAs($admin)->putJson($url, pilotPlanPayload(['name' => 'Old Pilot', 'is_free_trial' => false]))->assertOk();
    expect($plan->refresh()->is_free_trial)->toBeFalse();
});

it('answers a second free trial assignment with a plan_id error', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['price' => 0, 'has_1_month' => false, 'has_12_month' => false, 'duration_days' => 14, 'is_free_trial' => true]);
    $url = '/api/admin/therapists/'.EncryptedId::encode((int) $profile->id).'/subscriptions';
    $payload = ['plan_id' => EncryptedId::encode((int) $plan->id), 'duration_months' => 'd:14'];

    $this->actingAs($admin)->postJson($url, $payload)->assertOk();

    $this->actingAs($admin)->postJson($url, $payload)
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan_id.0', 'This therapist has already used a free trial. Assign a paid plan or add days instead.');
});

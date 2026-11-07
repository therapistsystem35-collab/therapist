<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function subscriptionTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    return $user;
}

it('rejects a guest and a patient from the subscription page', function (): void {
    $this->getJson('/api/physio/subscription')->assertUnauthorized();

    $this->actingAs(User::factory()->patient()->create());
    $this->getJson('/api/physio/subscription')->assertForbidden();
    $this->getJson('/api/physio/subscription/history')->assertForbidden();
    $this->postJson('/api/physio/subscription/cancel')->assertForbidden();
});

it('answers the subscription page and the history in their shape', function (): void {
    $this->actingAs(subscriptionTherapist());

    $this->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'plans_purchase_enabled',
            'subscribe_locked',
            'subscribe_locked_message',
            'account' => ['has_active_subscription', 'current_plan_id'],
            'usage' => ['patients', 'storage'],
            'trends',
            'patient_capacity' => ['base', 'extra', 'effective', 'label'],
            'periods',
            'plans',
            'maximum_yearly_saving',
            'contact_url',
            'whish_flash',
        ]]);

    $this->getJson('/api/physio/subscription/history')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'rows',
            'total',
            'history_total',
            'dates',
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ]]);

    $this->getJson('/api/physio/subscription/history?order=sideways')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order']);
});

it('rejects a checkout without a plan or with an unknown period, and a cancel without a plan', function (): void {
    $this->actingAs(subscriptionTherapist());

    $this->postJson('/api/physio/subscription', ['duration_months' => 7])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id', 'duration_months']);

    $this->postJson('/api/physio/subscription/cancel')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No active plan subscription was found.')
        ->assertJsonValidationErrors(['subscription' => 'No active plan subscription was found.']);
});

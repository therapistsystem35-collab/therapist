<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    $this->travelTo('2026-12-13 12:00:00');
});

function therapistEnding(string $name, ?string $endsAt, SubscriptionStatus $status = SubscriptionStatus::Active): void
{
    $user = User::factory()->therapist()->create(['first_name' => $name, 'middle_name' => null, 'last_name' => 'State']);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create(['subscription_ends_at' => $endsAt]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => payablePlan(20.0)->id, 'status' => $status]);
}

function everyState(): void
{
    therapistEnding('Active', '2027-02-01 12:00:00');
    therapistEnding('Expiring', '2026-12-18 12:00:00');
    therapistEnding('Grace', '2026-12-12 12:00:00');
    therapistEnding('Readonly', '2026-12-01 12:00:00');
    therapistEnding('Cancelled', '2027-01-02 12:00:00', SubscriptionStatus::Cancelled);
    therapistEnding('Trialless', null);
}

function adminList(array $query = [])
{
    return test()->actingAs(User::factory()->admin()->create())->getJson('/api/admin/therapists?'.http_build_query($query))->assertOk();
}

it('shows each therapist state with the time left', function (): void {
    everyState();

    $rows = collect(adminList()->json('data'))->mapWithKeys(fn (array $row): array => [explode(' ', $row['name'])[0] => $row['plan_state']]);

    expect($rows->all())->toEqualCanonicalizing([
        'Active' => ['state' => 'active', 'days' => 50],
        'Expiring' => ['state' => 'expiring', 'days' => 5],
        'Grace' => ['state' => 'grace', 'days' => 2],
        'Readonly' => ['state' => 'read_only', 'days' => 12],
        'Cancelled' => ['state' => 'cancelled', 'days' => 20],
        'Trialless' => ['state' => 'none', 'days' => null],
    ]);
});

it('filters and counts each state the same way', function (string $state, string $name): void {
    everyState();

    $response = adminList(['plan_state' => $state]);

    expect(collect($response->json('data'))->pluck('name')->all())->toBe(["{$name} State"])
        ->and($response->json("stats.states.{$state}"))->toBe(1);
})->with([
    ['active', 'Active'],
    ['expiring', 'Expiring'],
    ['grace', 'Grace'],
    ['read_only', 'Readonly'],
    ['cancelled', 'Cancelled'],
]);

it('treats a renewed therapist as active again, whatever was cancelled before', function (): void {
    therapistEnding('Back', '2027-02-01 12:00:00', SubscriptionStatus::Cancelled);
    $user = User::query()->where('first_name', 'Back')->firstOrFail();
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => payablePlan(20.0)->id, 'status' => SubscriptionStatus::Active]);

    expect(adminList(['plan_state' => 'active'])->json('data.0.plan_state.state'))->toBe('active')
        ->and(adminList(['plan_state' => 'cancelled'])->json('data'))->toBe([]);
});

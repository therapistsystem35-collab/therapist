<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    $this->travelTo('2026-12-13 12:00:00');
});

function assignAs(User $admin, int $profileId, int $planId, array $extra = [])
{
    return test()->actingAs($admin)->postJson('/api/admin/therapists/'.EncryptedId::encode($profileId).'/subscriptions', [
        'plan_id' => EncryptedId::encode($planId),
        'duration_months' => '1',
        ...$extra,
    ]);
}

it('starts today when an admin assigns a plan, and keeps the days left only when asked', function (array $extra, string $expected): void {
    [, $profile, $plan] = payingTherapist('2026-12-23 12:00:00');

    assignAs(User::factory()->admin()->create(), (int) $profile->id, (int) $plan->id, $extra)->assertSuccessful();

    expect(endsAt($profile))->toBe($expected);
})->with([
    'drop them' => [[], '2027-01-12 12:00:00'],
    'keep them' => [['keep_remaining_days' => '1'], '2027-01-22 12:00:00'],
]);

it('adds nothing for a plan that had already ended', function (): void {
    [, $profile, $plan] = payingTherapist('2026-12-01 12:00:00');

    assignAs(User::factory()->admin()->create(), (int) $profile->id, (int) $plan->id, ['keep_remaining_days' => '1'])->assertSuccessful();

    expect(endsAt($profile))->toBe('2027-01-12 12:00:00');
});

it('shows the admin every end date change with who did it', function (): void {
    [, $profile, $plan] = payingTherapist('2026-12-23 12:00:00');
    $admin = User::factory()->admin()->create(['first_name' => 'Sam', 'middle_name' => null, 'last_name' => 'Admin']);
    assignAs($admin, (int) $profile->id, (int) $plan->id)->assertSuccessful();

    $data = $this->actingAs($admin)->getJson('/api/admin/therapists/'.EncryptedId::encode((int) $profile->id).'/subscriptions')->assertOk()->json('data');

    expect($data['end_date_changes'][0])->toMatchArray([
        'old_ends_at' => '2026-12-23 12:00',
        'new_ends_at' => '2027-01-12 12:00',
        'reason' => 'admin_plan',
        'by' => 'Sam Admin',
        'reference' => null,
    ])
        ->and($data['history']['data'][0])->not->toHaveKey('receipt_payment_id');
});

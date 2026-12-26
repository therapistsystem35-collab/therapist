<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('lists therapists for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $profile->load('user');

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/therapists')
        ->assertOk()
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('data.0.email', $profile->user->email);

    $id = $response->json('data.0.id');

    expect($id)->toBeString()
        ->and(EncryptedId::decode($id))->toBe((int) $profile->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('refuses the therapist directory to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/therapists')
        ->assertForbidden();
});

it('shows a therapist and toggles the account', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $id = EncryptedId::encode((int) $profile->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists/'.$id)
        ->assertOk()
        ->assertJsonPath('data.email', $profile->user->email)
        ->assertJsonPath('data.is_active', true);

    $this->actingAs($admin)
        ->patchJson('/api/admin/therapists/'.$id.'/active', ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($profile->user->fresh()->is_active)->toBeFalse();
});

it('opens a therapist from the id the Filament admin put in its links (Laravel encrypt of the profile id)', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/therapists/'.urlencode(encrypt($profile->id)))
        ->assertOk()
        ->assertJsonPath('data.email', $profile->user->email);

    expect(EncryptedId::decode((string) $response->json('data.id')))->toBe((int) $profile->id);

    $this->actingAs($admin)->getJson('/api/admin/therapists/'.urlencode(encrypt('not-an-id')))->assertNotFound();
    $this->actingAs($admin)->getJson('/api/admin/therapists/garbage')->assertNotFound();
});

it('rejects a therapist create with no plan', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/therapists', [
            'first_name' => 'Nora',
            'last_name' => 'Haddad',
            'phone' => '+96170111222',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id']);
});

it('answers the directory with rows, numbered meta, stats and filter plans', function (): void {
    $admin = User::factory()->admin()->create();
    TherapistProfile::factory()->create();
    SubscriptionPlan::factory()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'initials', 'type', 'phone_display', 'email', 'subscription', 'is_active']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            'stats' => ['total', 'active', 'expiring_soon'],
            'plans' => [['id', 'name']],
            'phone_countries',
        ]);
});

it('rejects an unknown directory status with a stable field name', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists?status=deleted')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

it('answers the form options with active plans and phone countries', function (): void {
    $admin = User::factory()->admin()->create();
    SubscriptionPlan::factory()->create(['has_1_month' => true]);
    SubscriptionPlan::factory()->inactive()->create();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/therapists/options')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'plans' => [['id', 'name', 'price', 'durations', 'duration_days', 'allows_custom', 'discount']],
                'phone_countries',
            ],
        ]);

    expect($response->json('data.plans'))->toHaveCount(1);
});

it('words the durations a plan discount covers, for the "Applies to" line', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['has_1_month' => true, 'has_12_month' => true]);
    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'has_1_month' => true,
        'has_12_month' => true,
        'is_active' => true,
        'expiry_date' => null,
        'discount_type' => 'percentage',
        'discount_value' => 10,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/therapists/options')
        ->assertOk()
        ->assertJsonPath('data.plans.0.discount.durations', [1, 12])
        ->assertJsonPath('data.plans.0.discount.durations_label', '1 month & 12 months');
});

it('answers the detail, subscription, quota and activity tabs in their shapes', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    QuotaLimit::factory()->create(['therapist_id' => $profile->user_id]);
    $base = '/api/admin/therapists/'.EncryptedId::encode((int) $profile->id);

    $this->actingAs($admin)->getJson($base)->assertOk()->assertJsonStructure(['data' => [
        'id', 'name', 'email', 'initials', 'is_active', 'can_resend_activation', 'account_status',
        'subscription_plan', 'total_patients', 'phone_display', 'subscription_ends_state',
        'edit' => ['first_name', 'middle_name', 'last_name', 'email', 'phone', 'date_of_birth', 'type', 'license_nb', 'clinic_address'],
        'export' => ['status', 'progress_percent', 'current_step', 'patients_processed', 'total_patients', 'eta_seconds'],
        'storage', 'adjust_storage_quota',
    ]]);

    $this->actingAs($admin)->getJson($base.'/subscriptions')->assertOk()->assertJsonStructure(['data' => [
        'plan', 'status', 'renewal_date', 'ends_at', 'ends_at_human', 'days_remaining', 'ends_state',
        'history' => ['data', 'meta' => ['total', 'per_page', 'current_page', 'last_page']],
        'validity_days' => ['data', 'meta' => ['total', 'per_page', 'current_page', 'last_page']],
    ]]);

    $quota = $this->actingAs($admin)->getJson($base.'/quota')->assertOk()->assertJsonStructure(['data' => [
        'total_patients', 'max_patients', 'plan_max_patients', 'plan_max_patients_unlimited', 'extra_patients', 'patient_limit_breakdown', 'remaining_patients_label',
        'limits' => ['data' => [['id']], 'meta' => ['total', 'per_page', 'current_page', 'last_page']],
    ]]);
    expect(EncryptedId::decode((string) $quota->json('data.limits.data.0.id')))->toBeInt();

    $this->actingAs($admin)->getJson($base.'/activity')->assertOk()
        ->assertJsonStructure(['data' => ['activation', 'reminders', 'total', 'period_label']]);
});

it('keeps the write answers of the therapist page', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $limit = QuotaLimit::factory()->create(['therapist_id' => $profile->user_id]);
    $base = '/api/admin/therapists/'.EncryptedId::encode((int) $profile->id);

    $this->actingAs($admin)->postJson($base.'/quota', ['type' => 'patients', 'nb' => 3])
        ->assertCreated()->assertExactJson(['data' => ['added' => true]]);
    $this->actingAs($admin)->deleteJson($base.'/quota/'.EncryptedId::encode((int) $limit->id))
        ->assertOk()->assertExactJson(['data' => ['removed' => true]]);
    $this->actingAs($admin)->postJson($base.'/quota', ['type' => 'patients', 'nb' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors(['nb']);
    $this->actingAs($admin)->patchJson($base.'/active', [])
        ->assertUnprocessable()->assertJsonValidationErrors(['is_active']);
});

it('refuses every therapist page endpoint to a therapist', function (string $method, string $path): void {
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->create();
    $url = str_replace('{id}', EncryptedId::encode((int) $profile->id), $path);

    $this->actingAs($therapist)->json($method, $url)->assertForbidden();
})->with([
    ['GET', '/api/admin/therapists/options'],
    ['POST', '/api/admin/therapists'],
    ['GET', '/api/admin/therapists/{id}'],
    ['PUT', '/api/admin/therapists/{id}'],
    ['PATCH', '/api/admin/therapists/{id}/active'],
    ['DELETE', '/api/admin/therapists/{id}'],
    ['POST', '/api/admin/therapists/{id}/activation'],
    ['POST', '/api/admin/therapists/{id}/export'],
    ['GET', '/api/admin/therapists/{id}/subscriptions'],
    ['POST', '/api/admin/therapists/{id}/subscriptions'],
    ['POST', '/api/admin/therapists/{id}/subscription-days'],
    ['POST', '/api/admin/therapists/{id}/referral-gift'],
    ['GET', '/api/admin/therapists/{id}/quota'],
    ['POST', '/api/admin/therapists/{id}/quota'],
    ['GET', '/api/admin/therapists/{id}/activity'],
]);

it('redirects the therapists page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/therapists')
        ->assertOk()->assertSee('id="root"', false);
});

it('opens the therapist directory with the same expiry and activation criteria as the dashboard', function (): void {
    $this->freezeTime();
    $this->actingAs(User::factory()->admin()->create());
    $profiles = [];
    foreach ([-1, 1, 2, 7, 8, 30, 31] as $day) {
        $profile = TherapistProfile::factory()->create(['subscription_ends_at' => now()->addDays($day)]);
        $profile->user->forceFill(['account_claimed_at' => $day === 8 ? null : now(), 'blocked_at' => null, 'is_active' => true])->save();
        $profiles[$day] = $profile->user->email;
    }

    foreach ([
        'ending_within=expired' => [-1],
        'ending_within=current' => [1, 2, 7, 8, 30, 31],
        'ending_within=reminder' => [2, 7],
        'ending_within=next30&status=active' => [1, 2, 7, 8, 30],
        'status=pending' => [8],
    ] as $query => $days) {
        $response = $this->getJson('/api/admin/therapists?'.$query)->assertOk();
        expect(array_column($response->json('data'), 'email'))->toEqualCanonicalizing(
            array_map(fn ($day) => $profiles[$day], $days)
        );
    }
});

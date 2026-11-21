<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('returns the admin dashboard payload to an admin', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'therapist_stats' => ['total', 'active', 'expiring_soon'],
                'patient_stats' => ['total', 'active', 'disabled'],
                'subscription_stats' => ['active_count', 'expiring_seven_days'],
                'monthly_revenue' => ['current_label', 'prior_label', 'has_prior_data', 'change_label', 'change_positive'],
                'attention_stats' => ['expired_subscriptions', 'payment_alerts', 'high_storage_users', 'pending_activations'],
                'whatsapp_stats' => ['activation', 'reminders', 'total'],
                'storage_labels' => ['total', 'average'],
                'storage_therapist_count',
                'recent_activity',
            ],
        ]);
});

it('refuses the admin dashboard to a therapist', function (): void {
    $this->actingAs(User::factory()->therapist()->create())
        ->getJson('/api/admin/dashboard')
        ->assertForbidden();
});

it('lists only the requested admin and therapist accounts, with the viewer marked', function (): void {
    $viewer = User::factory()->admin()->create(['first_name' => 'Nora', 'last_name' => 'Admin']);
    $other = User::factory()->therapist()->create(['first_name' => 'Sam', 'last_name' => 'Clinic']);
    $patient = User::factory()->patient()->create(['first_name' => 'Hidden', 'last_name' => 'Patient']);

    $this->actingAs($viewer)
        ->postJson('/api/admin/dashboard/online-accounts', [
            'ids' => [$viewer->id, $other->id, $patient->id],
        ])
        ->assertOk()
        ->assertJsonStructure(['data' => [['name', 'role', 'is_you']]])
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.is_you', true)
        ->assertJsonPath('data.0.role', 'admin')
        ->assertJsonMissing(['name' => 'Hidden Patient']);
});

it('rejects a non-list of online account ids', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->postJson('/api/admin/dashboard/online-accounts', ['ids' => 'all'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);
});

it('sends the admin portal home to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard')
        ->assertOk()->assertSee('id="root"', false);
});

it('serves the admin home as React while the preview is off', function (): void {
    config(['theralink.react_preview' => false]);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertSee('id="root"', false);

    expect(spaDocumentBootstrap($response)['spa']['basename'])->toBe('');
});

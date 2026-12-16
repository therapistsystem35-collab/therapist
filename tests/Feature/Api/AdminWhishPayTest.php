<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/itel-service/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
        'services.whish.user_agent' => 'TheraLinkTest/1.0',
        'services.whish.public_base_url' => 'https://tunnel.example',
    ]);
});

it('shows whish configuration for an admin and hides the secret', function (): void {
    $admin = User::factory()->admin()->create();
    WhishPaymentIntent::query()->create([
        'external_id' => 'tl_admin_one',
        'purpose' => 'admin_test',
        'amount' => 1,
        'currency' => 'USD',
        'status' => 'pending',
        'initiated_by_user_id' => $admin->id,
        'event_log' => [],
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/whish-pay')
        ->assertOk()
        ->assertJsonPath('data.config.configured', true)
        ->assertJsonPath('data.config.currency', 'USD')
        ->assertJsonPath('data.selected.external_id', 'tl_admin_one')
        ->assertJsonPath('data.selected.amount_label', '$1.00 USD')
        ->assertJsonPath('data.selected.linked_records', 'payment #— · subscription #—')
        ->assertJsonPath('data.intents.0.summary', 'admin_test · $1.00 · pending');

    $response->assertJsonStructure(['data' => [
        'config' => ['enabled', 'configured', 'base_url', 'website_url', 'public_base_url', 'currency', 'success_callback_example'],
        'flash',
        'intents' => [['external_id', 'summary', 'last_error']],
        'selected' => ['external_id', 'status', 'purpose', 'amount_label', 'collect_url', 'last_error', 'payer_phone', 'linked_records', 'events', 'provider_response_json'],
    ]]);

    expect($response->json('data.config'))->not->toHaveKey('secret')
        ->and($response->json('data.config'))->not->toHaveKey('channel')
        ->and($response->getContent())->not->toContain('test-secret');
});

it('refuses whish pay to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/whish-pay')
        ->assertForbidden();
    $this->postJson('/api/admin/whish-pay/test-checkout')->assertForbidden();
    $this->postJson('/api/admin/whish-pay/intents/tl_any/refresh')->assertForbidden();
});

it('keeps a failed one dollar test on the page and records the intent', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => false,
            'code' => 'auth.session_not_exist',
            'dialog' => ['message' => 'Bad credentials'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->postJson('/api/admin/whish-pay/test-checkout')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['checkout']);

    expect($response->json('message'))->toContain('auth.session_not_exist')
        ->and($response->json())->not->toHaveKey('data')
        ->and(WhishPaymentIntent::query()->count())->toBe(1)
        ->and(WhishPaymentIntent::query()->first()?->status->value)->toBe('error')
        ->and(WhishPaymentIntent::query()->first()?->amount)->toBe(1.0);
});

it('returns the collect url from a one dollar test without changing the amount', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectUrl' => 'https://whish.test/collect/abc'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/whish-pay/test-checkout', ['amount' => 500])
        ->assertOk()
        ->assertJsonPath('data.collect_url', 'https://whish.test/collect/abc');

    $intent = WhishPaymentIntent::query()->first();
    expect($intent?->amount)->toBe(1.0)
        ->and($intent?->purpose->value)->toBe('admin_test')
        ->and($intent?->status->value)->toBe('pending');
});

it('refreshes the selected intent through the existing status check', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectStatus' => 'success', 'payerPhoneNumber' => '96170123456', 'amount' => 1, 'currency' => 'USD'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();
    WhishPaymentIntent::query()->create([
        'external_id' => 'tl_refresh_ok',
        'purpose' => 'admin_test',
        'amount' => 1,
        'currency' => 'USD',
        'status' => 'pending',
        'initiated_by_user_id' => $admin->id,
        'event_log' => [],
    ]);

    $this->actingAs($admin)
        ->postJson('/api/admin/whish-pay/intents/tl_refresh_ok/refresh')
        ->assertOk()
        ->assertExactJson(['data' => ['external_id' => 'tl_refresh_ok', 'status' => 'success']]);

    $this->getJson('/api/admin/whish-pay?external_id=tl_refresh_ok')
        ->assertOk()
        ->assertJsonPath('data.selected.status', 'success')
        ->assertJsonPath('data.selected.payer_phone', '96170123456');
});

it('reports an unknown intent on refresh as a field error', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/whish-pay/intents/tl_missing/refresh')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['external_id']);
});

it('redirects the whish page to the react preview and keeps the return flash', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->withSession([
            'whish_flash' => [
                'type' => 'success',
                'message' => 'Whish reported success for tl_back.',
                'external_id' => 'tl_back',
            ],
        ])
        ->get('/admin-dashboard/whish-pay')
        ->assertRedirect('/admin-dashboard/whish-pay?external_id=tl_back')
        ->assertSessionHas('whish_admin_flash.external_id', 'tl_back');
});

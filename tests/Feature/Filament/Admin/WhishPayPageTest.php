<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\WhishPay;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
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

it('renders the admin whish pay page for admins', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(WhishPay::class)
        ->assertSuccessful()
        ->assertSee('Pay $1 (test)')
        ->assertSee('Follow-up detail');
});

it('forbids non-admins from the whish pay page', function (): void {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(WhishPay::class)->assertForbidden();
});

it('surfaces create errors on the admin page without redirecting', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => false,
            'code' => 'auth.session_not_exist',
            'dialog' => ['message' => 'Bad credentials'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(WhishPay::class)
        ->call('payOneDollarTest')
        ->assertSet('panelMessageType', 'error')
        ->assertSee('auth.session_not_exist');

    expect(WhishPaymentIntent::query()->count())->toBe(1)
        ->and(WhishPaymentIntent::query()->first()?->status->value)->toBe('error');
});

it('acknowledges whish success callback with http 200', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectStatus' => 'success', 'payerPhoneNumber' => '96170123456'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();
    WhishPaymentIntent::query()->create([
        'external_id' => 'tl_cb_ok',
        'purpose' => 'admin_test',
        'amount' => 1,
        'currency' => 'USD',
        'status' => 'pending',
        'initiated_by_user_id' => $admin->id,
        'event_log' => [],
    ]);

    $this->get(route('whish.callback.success', ['externalId' => 'tl_cb_ok']))
        ->assertOk()
        ->assertSee('OK');

    expect(WhishPaymentIntent::query()->where('external_id', 'tl_cb_ok')->first()?->status->value)->toBe('success');
});

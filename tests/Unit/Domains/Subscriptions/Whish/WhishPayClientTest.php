<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Whish\WhishPayClient;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/itel-service/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
        'services.whish.user_agent' => 'TheraLinkTest/1.0 (https://theralink.cloud; test@theralink.cloud)',
        'services.whish.public_base_url' => 'https://tunnel.example',
    ]);
});

it('parses a successful create payment response', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectUrl' => 'https://whish.money/pay/abc'],
        ], 200),
    ]);

    $result = app(WhishPayClient::class)->createPayment([
        'amount' => '1.00',
        'currency' => 'USD',
        'invoice' => 'Test',
        'externalId' => 'tl_test',
        'successCallbackUrl' => 'https://tunnel.example/whish/callback/success?externalId=tl_test',
        'failureCallbackUrl' => 'https://tunnel.example/whish/callback/failure?externalId=tl_test',
        'successRedirectUrl' => 'https://tunnel.example/whish/redirect/success?externalId=tl_test',
        'failureRedirectUrl' => 'https://tunnel.example/whish/redirect/failure?externalId=tl_test',
    ]);

    expect($result->ok)->toBeTrue()
        ->and($result->data['collectUrl'] ?? null)->toBe('https://whish.money/pay/abc');
});

it('treats body status false with code 500 as pending unknown', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => false,
            'code' => '500',
            'data' => null,
        ], 200),
    ]);

    $result = app(WhishPayClient::class)->getPaymentStatus('tl_test', 'USD');

    expect($result->ok)->toBeFalse()
        ->and($result->pendingUnknown)->toBeTrue()
        ->and($result->code)->toBe('500');
});

it('surfaces whish error codes from create payment', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => false,
            'code' => 'currency.not_supported',
            'dialog' => ['message' => 'Bad currency'],
            'data' => null,
        ], 200),
    ]);

    $result = app(WhishPayClient::class)->createPayment([
        'amount' => '1.00',
        'currency' => 'EUR',
        'invoice' => 'Test',
        'externalId' => 'tl_test',
        'successCallbackUrl' => 'https://tunnel.example/ok',
        'failureCallbackUrl' => 'https://tunnel.example/fail',
        'successRedirectUrl' => 'https://tunnel.example/ok-r',
        'failureRedirectUrl' => 'https://tunnel.example/fail-r',
    ]);

    expect($result->ok)->toBeFalse()
        ->and($result->code)->toBe('currency.not_supported')
        ->and($result->errorSummary())->toContain('currency.not_supported');
});

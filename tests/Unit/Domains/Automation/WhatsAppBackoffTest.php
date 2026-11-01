<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Support\WhatsAppBackoff;
use App\Domains\Automation\Support\WhatsAppMessagingLimit;

it('doubles a Meta throughput backoff from its base up to its cap, with up to one base of jitter', function (): void {
    $deferred = new WhatsAppSendDeferred(WhatsAppDeferralReason::MetaThroughput);

    foreach ([1 => 5, 2 => 10, 3 => 20, 4 => 40, 5 => 80, 6 => 160, 7 => 300, 12 => 300] as $retry => $expected) {
        for ($i = 0; $i < 20; $i++) {
            expect(WhatsAppBackoff::delay($deferred, $retry))->toBeGreaterThanOrEqual($expected)->toBeLessThanOrEqual($expected + 5);
        }
    }
});

it('backs off pair rate from its own base and cap', function (): void {
    $deferred = new WhatsAppSendDeferred(WhatsAppDeferralReason::MetaPairRate);

    foreach ([1 => 10, 2 => 20, 6 => 320, 7 => 600, 9 => 600] as $retry => $expected) {
        expect(WhatsAppBackoff::delay($deferred, $retry))->toBeGreaterThanOrEqual($expected)->toBeLessThanOrEqual($expected + 10);
    }
});

it('waits a budget deferral out with jitter that widens with each deferral up to 30 seconds', function (): void {
    $deferred = new WhatsAppSendDeferred(WhatsAppDeferralReason::RecipientGap, 7);

    for ($i = 0; $i < 30; $i++) {
        expect(WhatsAppBackoff::delay($deferred, 0, 0))->toBeBetween(7, 8)
            ->and(WhatsAppBackoff::delay($deferred, 0, 4))->toBeBetween(7, 12)
            ->and(WhatsAppBackoff::delay($deferred, 0, 500))->toBeBetween(7, 37);
    }
});

it('classifies 130429, 131048 and 80007 as throughput throttles and 131056 as pair rate', function (int $code, WhatsAppDeferralReason $reason): void {
    $graph = new MetaWhatsAppApiException('throttled', $code);
    $delivery = new MessageDeliveryException('WhatsApp delivery throttled', $code, $graph);

    expect($graph->isThrottle())->toBeTrue()
        ->and($graph->isPermanent())->toBeFalse()
        ->and($graph->throttleReason())->toBe($reason)
        ->and($delivery->isThrottle())->toBeTrue()
        ->and($delivery->isPermanent())->toBeFalse();
})->with([
    '130429' => [130429, WhatsAppDeferralReason::MetaThroughput],
    '131048' => [131048, WhatsAppDeferralReason::MetaThroughput],
    '80007' => [80007, WhatsAppDeferralReason::MetaThroughput],
    '131056' => [131056, WhatsAppDeferralReason::MetaPairRate],
]);

it('keeps a bookkeeping failure after delivery retryable while a pre-call refusal stays permanent', function (): void {
    expect(MessageDeliveryException::afterDelivery('state could not be persisted')->isPermanent())->toBeFalse()
        ->and((new MessageDeliveryException('Meta template is not set'))->isPermanent())->toBeTrue()
        ->and((new MessageDeliveryException('x', 0, new MetaWhatsAppApiException('x', 131026)))->isPermanent())->toBeTrue();
});

it('reads a messaging limit as a number or a tier name', function (string $raw, ?int $limit): void {
    expect(WhatsAppMessagingLimit::parse($raw))->toBe($limit);
})->with([
    ['2000', 2000],
    ['TIER_2K', 2000],
    ['TIER_250', 250],
    ['tier_10k', 10000],
    ['TIER_100K', 100000],
    ['TIER_1M', 1000000],
    ['TIER_UNLIMITED', null],
    ['FLAGGED', null],
    ['0', null],
]);

it('recognises an unlimited tier', function (): void {
    expect(WhatsAppMessagingLimit::isUnlimited('TIER_UNLIMITED'))->toBeTrue()
        ->and(WhatsAppMessagingLimit::isUnlimited('unlimited'))->toBeTrue()
        ->and(WhatsAppMessagingLimit::isUnlimited('TIER_2K'))->toBeFalse();
});

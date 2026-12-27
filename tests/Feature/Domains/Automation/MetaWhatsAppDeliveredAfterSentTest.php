<?php

declare(strict_types=1);

use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

/**
 * Audit test (docs/najdi/audits/whatsapp-delivered-status-lost.md): does a "delivered" status land
 * after a "sent" for the same wamid when the payload carries the BSUID-era fields (contacts, user_id,
 * recipient_user_id) and no recipient_id? Helpers are prefixed so they never clash with the
 * file-scope helpers in MetaWhatsAppWebhookTest.php.
 */
const BSUID_PHONE_NUMBER_ID = '1448175831706017';

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-token',
        'services.meta_whatsapp.phone_number_id' => BSUID_PHONE_NUMBER_ID,
        'services.meta_whatsapp.app_secret' => 'app-secret',
    ]);
    Cache::flush();
});

/**
 * One status body shaped like Meta's BSUID rollout: no recipient_id, with user ids and a contacts array.
 */
function bsuidStatusBody(string $wamid, string $status, int $timestamp): string
{
    return (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '1847330349596877',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '96170000000', 'phone_number_id' => BSUID_PHONE_NUMBER_ID],
                    'contacts' => [[
                        'profile' => ['name' => 'Rana', 'username' => '@rana'],
                        'user_id' => 'LB.13491208655302741918',
                    ]],
                    'statuses' => [[
                        'id' => $wamid,
                        'status' => $status,
                        'timestamp' => (string) $timestamp,
                        'user_id' => 'LB.13491208655302741918',
                        'recipient_user_id' => 'LB.13491208655302741918',
                        'conversation' => ['id' => 'conv-1', 'origin' => ['type' => 'utility']],
                        'pricing' => ['billable' => true, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular'],
                    ]],
                ],
            ]],
        ]],
    ]);
}

function bsuidPost(string $body): TestResponse
{
    return test()->call('POST', '/webhooks/meta/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
    ], $body);
}

it('lands sent then delivered then read for one wamid when recipient_id is absent', function (): void {
    app(IOutboundMessageRepository::class)->recordAccepted('wamid.BSUID1', 'reminder_clinic', null, null, 'accepted', 'meta', null);

    bsuidPost(bsuidStatusBody('wamid.BSUID1', 'sent', 1790000000))->assertOk();
    expect(OutboundMessage::query()->sole()->status)->toBe('sent');

    bsuidPost(bsuidStatusBody('wamid.BSUID1', 'delivered', 1790000002))->assertOk();
    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe('delivered')
        ->and($row->delivered_at?->timestamp)->toBe(1790000002);

    bsuidPost(bsuidStatusBody('wamid.BSUID1', 'read', 1790000005))->assertOk();
    expect(OutboundMessage::query()->sole()->status)->toBe('read');
});

it('lands delivered carrying the same timestamp as sent', function (): void {
    app(IOutboundMessageRepository::class)->recordAccepted('wamid.BSUID2', 'reminder_clinic', null, null, 'accepted', 'meta', null);

    bsuidPost(bsuidStatusBody('wamid.BSUID2', 'sent', 1790000000))->assertOk();
    bsuidPost(bsuidStatusBody('wamid.BSUID2', 'delivered', 1790000000))->assertOk();

    expect(OutboundMessage::query()->sole()->status)->toBe('delivered');
});

<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    config(['app.timezone' => 'Asia/Beirut']);
    Carbon::setTestNow(Carbon::create(2026, 11, 4, 12, 0, 0, 'Asia/Beirut'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function waAdminMessage(array $attributes = []): OutboundMessage
{
    $row = new OutboundMessage;
    $row->forceFill([
        'channel' => 'whatsapp',
        'provider' => 'meta',
        'template_key' => 'login_ready',
        'status' => OutboundMessage::STATUS_SENT,
        'queued_at' => now()->subHour(),
        'sent_at' => now()->subHour(),
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
        ...$attributes,
    ])->save();

    return $row;
}

it('rejects a guest with 401 and a non-admin with 403', function (): void {
    $row = waAdminMessage();
    $id = rawurlencode(EncryptedId::encode((int) $row->id));

    $this->getJson('/api/admin/whatsapp-messages')->assertUnauthorized();
    $this->getJson('/api/admin/whatsapp-messages/'.$id)->assertUnauthorized();

    foreach (['therapist', 'patient'] as $role) {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->getJson('/api/admin/whatsapp-messages')->assertForbidden();
        $this->actingAs($user)->getJson('/api/admin/whatsapp-messages/'.$id)->assertForbidden();
    }
});

it('lists messages for an admin with meta, summary, options and period, and never a phone or text', function (): void {
    $admin = User::factory()->admin()->create();
    waAdminMessage();
    waAdminMessage(['status' => 'delivered', 'delivered_at' => now()->subMinutes(50)]);
    waAdminMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now()->subMinutes(5), 'error_code' => '190']);
    waAdminMessage(['created_at' => now()->subDays(30)]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'sent_iso', 'sent_label', 'from_name', 'to_name', 'type_key', 'type_label', 'status', 'status_label', 'status_tone', 'progress', 'is_problem', 'is_backfill', 'status_title', 'reason']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
            'summary' => ['sent', 'delivered', 'read', 'read_percent', 'problems', 'not_sent', 'failed', 'failure_rate', 'top_reason'],
            'options' => ['therapists', 'reasons', 'per_page'],
            'period' => ['preset', 'from', 'to', 'first_message_at'],
        ])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('period.preset', '7d')
        ->assertJsonPath('summary.delivered', 1)
        ->assertJsonPath('summary.not_sent', 1)
        ->assertJsonPath('summary.top_reason.reason', 'access_token');

    $first = $response->json('data.0');

    expect(EncryptedId::decode($first['id']))->toBeInt()
        ->and($first)->not->toHaveKeys(['phone', 'message', 'recipient_hash']);

    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages?status=problems')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages?period=all')
        ->assertOk()
        ->assertJsonPath('meta.total', 4);
});

it('rejects unknown filter values with the field name', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages?status=bogus&type=fax&period=forever&per_page=7&therapist=nope')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status', 'type', 'period', 'per_page', 'therapist']);

    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages?period=custom')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from', 'to']);
});

it('answers 404 for an id that is not an encrypted id or has no message', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->getJson('/api/admin/whatsapp-messages/not-an-id')->assertNotFound();
    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages/'.rawurlencode(EncryptedId::encode(999_999)))
        ->assertNotFound();
});

it('shows one message in full from its outbound row', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->patient()->create(['first_name' => 'Karim', 'middle_name' => null, 'last_name' => 'Nassar']);
    $row = waAdminMessage([
        'template_key' => 'login_ready',
        'user_id' => $user->id,
        'provider_sid' => 'wamid.LOGIN',
        'status' => 'delivered',
        'delivered_at' => now()->subMinutes(50),
        'button_taps' => 2,
        'last_button_text' => 'Log in',
        'last_button_at' => now()->subMinutes(30),
        'pricing_category' => 'utility',
        'billable' => true,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages/'.rawurlencode(EncryptedId::encode((int) $row->id)))
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'is_reminder', 'sent_iso', 'sent_label', 'from_name', 'to_name', 'phone', 'therapist_id', 'patient_id',
            'type_key', 'type_label', 'status', 'status_label', 'status_tone', 'progress', 'is_backfill',
            'message' => ['stored', 'header', 'footer', 'buttons', 'ltr_text', 'rtl_text', 'copy_version'],
            'problem', 'not_sent_reason', 'timeline', 'taps', 'clicks', 'pricing', 'raw_retention_days',
        ]])
        ->assertJsonPath('data.is_reminder', false)
        ->assertJsonPath('data.to_name', 'Karim Nassar')
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.message.stored', false)
        ->assertJsonPath('data.problem', null)
        ->assertJsonPath('data.taps.0.label', 'Log in (last of 2 taps)')
        ->assertJsonPath('data.pricing.billable', 'Yes');

    expect(EncryptedId::decode($response->json('data.id')))->toBe((int) $row->id)
        ->and(collect($response->json('data.timeline'))->pluck('type')->all())->toContain('sent_at', 'delivered_at');

    $failed = waAdminMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now()->subMinutes(5), 'error_code' => '190']);

    $this->actingAs($admin)
        ->getJson('/api/admin/whatsapp-messages/'.rawurlencode(EncryptedId::encode((int) $failed->id)))
        ->assertOk()
        ->assertJsonPath('data.status', 'not_sent')
        ->assertJsonPath('data.problem.label', 'Access token expired')
        ->assertJsonPath('data.problem.code', '190');
});

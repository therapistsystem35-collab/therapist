<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

beforeEach(function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

/**
 * One real reminder two days ago, and auto replies around it: one with no therapist (as they are
 * written), one attributed to the therapist, and an older delivered one. Only the reminder counts.
 */
function autoReplySeed(int $therapistId): void
{
    $row = fn (string $sid, string $template, ?int $therapist, int $daysAgo, array $extra = []): array => array_merge([
        'therapist_id' => $therapist, 'template_key' => $template, 'provider' => 'meta', 'provider_sid' => $sid, 'status' => 'sent',
        'sent_at' => now()->subDays($daysAgo), 'delivered_at' => null, 'failed_at' => null,
        'created_at' => now()->subDays($daysAgo), 'updated_at' => now(),
    ], $extra);

    DB::table('outbound_messages')->insert([
        $row('wamid.REAL', 'reminder_clinic', $therapistId, 2, ['status' => 'delivered', 'delivered_at' => now()->subDays(2)]),
        $row('wamid.AR1', OutboundMessage::TEMPLATE_AUTO_REPLY, null, 2, ['status' => 'failed', 'failed_at' => now()->subDays(2)]),
        $row('wamid.AR2', OutboundMessage::TEMPLATE_AUTO_REPLY, $therapistId, 2, ['status' => 'failed', 'failed_at' => now()->subDays(2)]),
        $row('wamid.AR3', OutboundMessage::TEMPLATE_AUTO_REPLY, null, 5, ['status' => 'delivered', 'delivered_at' => now()->subDays(5)]),
    ]);
}

it('leaves auto replies out of every WhatsApp group, All included, and out of the totals', function (): void {
    [$t] = aaTherapist();
    autoReplySeed((int) $t->id);

    $usage = aaSection('usage')['whatsapp'];
    $index = array_search('Oct 10', $usage['labels'], true);

    expect($usage['groups']['all']['sent'][$index])->toBe(1)
        ->and($usage['groups']['all']['failed'][$index])->toBe(0)
        ->and($usage['groups']['reminder_clinic']['sent'][$index])->toBe(1)
        ->and(array_sum($usage['groups']['all']['sent']))->toBe(1)
        ->and(array_sum(array_filter($usage['groups']['all']['delivered'], 'is_int')))->toBe(1)
        ->and($usage['stats']['total'])->toBe(1)
        ->and($usage['stats']['failed'])->toBe(0)
        // The older delivered auto reply does not move the start of delivery tracking.
        ->and($usage['delivery_started_on'])->toBe('2026-10-10');
});

it('leaves auto replies out of the per therapist WhatsApp usage, with and without a therapist filter', function (): void {
    [$t] = aaTherapist();
    autoReplySeed((int) $t->id);

    $usage = aaSection('usage', filters: ['therapist' => $t->id])['whatsapp'];

    expect(array_sum($usage['groups']['all']['sent']))->toBe(1)
        ->and($usage['stats']['total'])->toBe(1);
});

it('leaves auto replies out of the daily snapshot counts and template breakdown', function (): void {
    [$t] = aaTherapist();
    autoReplySeed((int) $t->id);

    $rows = collect(app(IAdminAnalyticsSnapshotRepository::class)->buildRows(CarbonImmutable::now()->subDays(2), eventsOnly: true))
        ->keyBy('therapist_id');
    $row = $rows->get((int) $t->id);

    expect($row['wa_sent'])->toBe(1)
        ->and($row['wa_failed'])->toBe(0)
        ->and(array_keys(json_decode($row['wa_by_template'], true)))->toBe(['reminder_clinic']);
});

it('never counts auto replies in TherapistWhatsAppUsageService', function (): void {
    [$t] = aaTherapist();
    autoReplySeed((int) $t->id);
    AuditLog::query()->create([
        'action' => 'whatsapp.inbound_autoreplied',
        'new_values' => ['channel' => 'whatsapp', 'sender_masked' => '+961 ** *** 555', 'therapist_matched' => true],
    ]);

    $usage = app(TherapistWhatsAppUsageService::class)->getUsage((int) $t->id, 'monthly', null, null);

    expect($usage->activation)->toBe(0)
        ->and($usage->reminders)->toBe(0)
        ->and($usage->total)->toBe(0);
});

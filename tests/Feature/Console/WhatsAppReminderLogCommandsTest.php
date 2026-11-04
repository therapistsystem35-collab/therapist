<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function commandsReminderRow(array $attributes = []): AppointmentReminderMessage
{
    return AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => 'live',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Sent,
        'occurred_at' => now(),
        ...$attributes,
    ]);
}

function commandsEvent(AppointmentReminderMessage $message, Carbon $receivedAt): AppointmentReminderMessageEvent
{
    return AppointmentReminderMessageEvent::query()->forceCreate([
        'message_id' => $message->id,
        'type' => ReminderMessageEventType::Delivered,
        'occurred_at' => $receivedAt,
        'received_at' => $receivedAt,
        'raw' => ['status' => 'delivered'],
        'dedupe_key' => (string) Str::uuid(),
    ]);
}

// ─── Retention prune ────────────────────────────────────────────────────────

it('clears raw payloads after 30 days and deletes rows, timelines and clicks after 180', function (): void {
    $old = commandsReminderRow(['occurred_at' => now()->subDays(181)]);
    $oldEvent = commandsEvent($old, now()->subDays(181));
    $recent = commandsReminderRow(['occurred_at' => now()->subDays(40)]);
    $agedEvent = commandsEvent($recent, now()->subDays(40));
    $freshEvent = commandsEvent($recent, now()->subDays(2));
    AppointmentLinkClick::query()->create(['appointment_schedule_id' => 1, 'purpose' => 'map', 'clicked_at' => now()->subDays(181)]);
    AppointmentLinkClick::query()->create(['appointment_schedule_id' => 1, 'purpose' => 'map', 'clicked_at' => now()->subDays(10)]);

    $this->artisan('theralink:prune-whatsapp-reminder-log')
        ->expectsOutputToContain('deleted 1 reminder(s) and 1 link click(s)')
        ->assertSuccessful();

    expect(AppointmentReminderMessage::query()->find($old->id))->toBeNull()
        ->and(AppointmentReminderMessageEvent::query()->find($oldEvent->id))->toBeNull()
        ->and($agedEvent->fresh()->raw)->toBeNull()
        ->and($agedEvent->fresh())->not->toBeNull()
        ->and($freshEvent->fresh()->raw)->toBe(['status' => 'delivered'])
        ->and(AppointmentLinkClick::query()->count())->toBe(1);
});

it('is scheduled daily', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('theralink:prune-whatsapp-reminder-log');
});

// ─── Backfill ───────────────────────────────────────────────────────────────

/**
 * @return array{meta: AppointmentSchedule, twilio: AppointmentSchedule, failed: AppointmentSchedule}
 */
function backfillSources(): array
{
    $therapist = User::factory()->therapist()->create(['first_name' => 'Maya', 'middle_name' => null, 'last_name' => 'Haddad']);
    $appointment = static fn (string $first) => AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => Patient::factory()->create([
            'therapist_id' => $therapist->id,
            'user_id' => User::factory()->patient()->create(['first_name' => $first, 'middle_name' => null, 'last_name' => 'Saleh'])->id,
        ])->id,
        'date' => '2026-11-10',
        'time' => '14:30:00',
        'location_type' => 'clinic',
    ]);
    $meta = $appointment('Rana');
    $twilio = $appointment('Omar');
    $failed = $appointment('Lina');
    $at = Carbon::parse('2026-11-02 09:00:00');

    $outbound = new OutboundMessage;
    $outbound->forceFill([
        'therapist_id' => $therapist->id, 'provider' => 'meta', 'template_key' => 'reminder_clinic', 'provider_sid' => 'wamid.OLD',
        'context_type' => 'appointment', 'context_id' => $meta->id, 'status' => 'read', 'recipient_hash' => str_repeat('a', 64),
        'queued_at' => $at, 'sent_at' => $at, 'delivered_at' => $at->copy()->addSeconds(5), 'read_at' => $at->copy()->addMinutes(3),
        'created_at' => $at, 'updated_at' => $at,
    ])->save();
    // The same send, also audited: covered by the outbound row, not inserted twice.
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $meta->id, 'new_values' => ['recipient_kind' => 'guardian', 'location_type' => 'clinic'], 'created_at' => $at->copy()->addSecond()]);
    // A Twilio send: only the audit and a Twilio outbound row with no appointment.
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $twilio->id, 'new_values' => ['recipient_kind' => 'patient', 'location_type' => 'clinic', 'content_sid' => 'HX1', 'appointment_start' => '2026-11-10T14:30:00+02:00'], 'created_at' => $at->copy()->addHour()]);
    $twilioRow = new OutboundMessage;
    $twilioRow->forceFill(['therapist_id' => $therapist->id, 'provider' => 'twilio', 'template_key' => 'reminder_clinic', 'provider_sid' => 'SM1', 'status' => 'delivered', 'delivered_at' => $at->copy()->addHour()->addSeconds(4), 'created_at' => $at->copy()->addHour(), 'updated_at' => $at->copy()->addHour()])->save();
    AuditLog::query()->forceCreate(['action' => 'reminder.failed_final', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $failed->id, 'new_values' => ['error' => 'WhatsApp delivery failed: recipient +961 70 *** is not valid', 'location_type' => 'clinic'], 'created_at' => $at->copy()->addHours(2)]);
    // Outside the range, never read.
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $failed->id, 'new_values' => [], 'created_at' => Carbon::parse('2026-10-20 09:00:00')]);

    return ['meta' => $meta, 'twilio' => $twilio, 'failed' => $failed];
}

function backfillChecksum(): string
{
    return md5(json_encode([
        DB::table('outbound_messages')->orderBy('id')->get(),
        DB::table('audit_logs')->orderBy('id')->get(),
        DB::table('appointment_schedules')->orderBy('id')->get(),
    ]));
}

it('writes nothing in a dry run and says what it would insert', function (): void {
    backfillSources();

    $this->artisan('theralink:backfill-whatsapp-reminder-log')
        ->expectsOutputToContain('Dry run, nothing is written')
        ->expectsOutputToContain('Would insert 3 row(s)')
        ->assertSuccessful();

    expect(AppointmentReminderMessage::query()->count())->toBe(0);
});

it('inserts older records once, labelled backfill, without text or phone, and leaves every source row as it was', function (): void {
    $sources = backfillSources();
    $before = backfillChecksum();

    $this->artisan('theralink:backfill-whatsapp-reminder-log --execute')
        ->expectsOutputToContain('Inserted 3 row(s)')
        ->assertSuccessful();

    $rows = AppointmentReminderMessage::query()->get()->keyBy('appointment_schedule_id');
    $meta = $rows[$sources['meta']->id];
    $twilio = $rows[$sources['twilio']->id];
    $failed = $rows[$sources['failed']->id];

    expect($rows)->toHaveCount(3)
        ->and($rows->every(static fn (AppointmentReminderMessage $row): bool => $row->source === 'backfill' && $row->rendered_text === null && $row->recipient_phone === null && $row->body_parameters === null))->toBeTrue()
        ->and($meta->wamid)->toBe('wamid.OLD')
        ->and($meta->status)->toBe(ReminderMessageStatus::Read)
        ->and($meta->recipient_kind)->toBe('guardian')
        ->and($meta->patient_name)->toBe('Rana Saleh')
        ->and($meta->therapist_name)->toBe('Maya Haddad')
        ->and($twilio->provider)->toBe('twilio')
        ->and($twilio->status)->toBe(ReminderMessageStatus::Delivered)
        ->and($twilio->appointment_time)->toBe('14:30:00')
        ->and($failed->status)->toBe(ReminderMessageStatus::Rejected)
        ->and($failed->error_message)->toContain('not valid')
        ->and(backfillChecksum())->toBe($before);

    $this->artisan('theralink:backfill-whatsapp-reminder-log --execute')
        ->expectsOutputToContain('Inserted 0 row(s)')
        ->assertSuccessful();

    expect(AppointmentReminderMessage::query()->count())->toBe(3)
        ->and(backfillChecksum())->toBe($before);
});

it('does not duplicate a reminder the live log already holds, nor change it', function (): void {
    $sources = backfillSources();
    $live = commandsReminderRow(['appointment_schedule_id' => $sources['meta']->id, 'wamid' => 'wamid.OLD', 'occurred_at' => Carbon::parse('2026-11-02 09:00:00'), 'patient_name' => 'Live name']);

    $this->artisan('theralink:backfill-whatsapp-reminder-log --execute')->assertSuccessful();

    expect(AppointmentReminderMessage::query()->where('appointment_schedule_id', $sources['meta']->id)->count())->toBe(1)
        ->and($live->fresh()->patient_name)->toBe('Live name')
        ->and($live->fresh()->source)->toBe('live');
});

it('refuses a malformed date', function (): void {
    $this->artisan('theralink:backfill-whatsapp-reminder-log --from=yesterday')->assertFailed();
});

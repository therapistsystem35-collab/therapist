<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Actions\ProcessWhatsAppStatusAction;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Therapists\Models\TherapistProfile;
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

it('clears raw payloads after 30 days and clicks after 180, and keeps every reminder row', function (): void {
    $old = commandsReminderRow(['occurred_at' => now()->subDays(181)]);
    $oldEvent = commandsEvent($old, now()->subDays(181));
    $recent = commandsReminderRow(['occurred_at' => now()->subDays(40)]);
    $agedEvent = commandsEvent($recent, now()->subDays(40));
    $freshEvent = commandsEvent($recent, now()->subDays(2));
    AppointmentLinkClick::query()->create(['appointment_schedule_id' => 1, 'purpose' => 'map', 'clicked_at' => now()->subDays(181)]);
    AppointmentLinkClick::query()->create(['appointment_schedule_id' => 1, 'purpose' => 'map', 'clicked_at' => now()->subDays(10)]);

    $this->artisan('theralink:prune-whatsapp-reminder-log')
        ->expectsOutputToContain('deleted 1 link click(s)')
        ->assertSuccessful();

    expect(AppointmentReminderMessage::query()->find($old->id))->not->toBeNull()
        ->and($oldEvent->fresh())->not->toBeNull()
        ->and($oldEvent->fresh()->raw)->toBeNull()
        ->and($agedEvent->fresh()->raw)->toBeNull()
        ->and($freshEvent->fresh()->raw)->toBe(['status' => 'delivered'])
        ->and(AppointmentLinkClick::query()->count())->toBe(1);
});

it('is scheduled daily', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('theralink:prune-whatsapp-reminder-log');
});

// ─── Backfill ───────────────────────────────────────────────────────────────

/**
 * Meta cutover at 2026-11-02 09:00 (the first Meta outbound row). One send per source:
 *  - meta: a logged Meta reminder (outbound wamid.OLD) and its audit: already in outbound_messages;
 *  - twilio: a reminder audit with a Twilio content SID: never inserted anywhere;
 *  - failed: a final reminder failure only in the audit log;
 *  - liveOnly: a reminder the reminder log has (wamid.LIVEONLY) but outbound_messages lost, with an
 *    orphan "read" waiting for it;
 *  - a subscription expiry delivery and a logged therapist activation.
 *
 * @return array{meta: AppointmentSchedule, twilio: AppointmentSchedule, failed: AppointmentSchedule, liveOnly: AppointmentSchedule, therapist: User}
 */
function backfillSources(): array
{
    $therapist = User::factory()->therapist()->create(['first_name' => 'Maya', 'middle_name' => null, 'last_name' => 'Haddad']);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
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
    $liveOnly = $appointment('Nour');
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
    // A Twilio send after the cutover (rollback window): the audit and a Twilio outbound row.
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $twilio->id, 'new_values' => ['recipient_kind' => 'patient', 'location_type' => 'clinic', 'content_sid' => 'HX1', 'appointment_start' => '2026-11-10T14:30:00+02:00'], 'created_at' => $at->copy()->addHour()]);
    $twilioRow = new OutboundMessage;
    $twilioRow->forceFill(['therapist_id' => $therapist->id, 'provider' => 'twilio', 'template_key' => 'reminder_clinic', 'provider_sid' => 'SM1', 'status' => 'delivered', 'delivered_at' => $at->copy()->addHour()->addSeconds(4), 'created_at' => $at->copy()->addHour(), 'updated_at' => $at->copy()->addHour()])->save();
    AuditLog::query()->forceCreate(['action' => 'reminder.failed_final', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $failed->id, 'new_values' => ['error' => 'WhatsApp delivery failed: recipient +961 70 *** is not valid', 'location_type' => 'clinic'], 'created_at' => $at->copy()->addHours(2)]);
    commandsReminderRow([
        'appointment_schedule_id' => $liveOnly->id, 'therapist_id' => $therapist->id, 'wamid' => 'wamid.LIVEONLY', 'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => $at->copy()->addHours(3), 'accepted_at' => $at->copy()->addHours(3), 'delivered_at' => $at->copy()->addHours(3)->addSeconds(5), 'recipient_hash' => str_repeat('b', 64),
    ]);
    app(ProcessWhatsAppStatusAction::class)->execute('wamid.LIVEONLY', 'read', $at->copy()->addHours(3)->addMinutes(2)->getTimestamp(), null, null);
    SubscriptionExpiryWhatsAppDelivery::query()->forceCreate(['therapist_profile_id' => $profile->id, 'captured_subscription_ends_at' => $at->copy()->addDay(), 'status' => 'sent', 'sent_at' => $at->copy()->addHours(4), 'created_at' => $at->copy()->addHours(4), 'updated_at' => $at->copy()->addHours(4)]);
    // An activation the outbound log already holds: covered.
    $activation = new OutboundMessage;
    $activation->forceFill(['therapist_id' => $therapist->id, 'user_id' => $therapist->id, 'provider' => 'meta', 'template_key' => 'activation', 'provider_sid' => 'wamid.ACT', 'context_type' => 'user', 'context_id' => $therapist->id, 'status' => 'sent', 'created_at' => $at->copy()->addHours(5), 'updated_at' => $at->copy()->addHours(5)])->save();
    AuditLog::query()->forceCreate(['action' => 'therapist.activation_message_sent', 'entity_type' => User::class, 'entity_id' => $therapist->id, 'new_values' => [], 'created_at' => $at->copy()->addHours(5)->addSeconds(2)]);
    // Before the Meta cutover and outside the range: never read.
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $failed->id, 'new_values' => ['location_type' => 'clinic'], 'created_at' => Carbon::parse('2026-11-01 10:00:00')]);
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $failed->id, 'new_values' => [], 'created_at' => Carbon::parse('2026-10-20 09:00:00')]);

    return ['meta' => $meta, 'twilio' => $twilio, 'failed' => $failed, 'liveOnly' => $liveOnly, 'therapist' => $therapist];
}

/** Every source row and every log row that existed before the run, as they are now. */
function backfillChecksum(int $outboundUpTo, int $remindersUpTo): string
{
    return md5(json_encode([
        DB::table('outbound_messages')->where('id', '<=', $outboundUpTo)->orderBy('id')->get(),
        DB::table('appointment_reminder_messages')->where('id', '<=', $remindersUpTo)->orderBy('id')->get(),
        DB::table('audit_logs')->orderBy('id')->get(),
        DB::table('appointment_schedules')->orderBy('id')->get(),
        DB::table('subscription_expiry_whatsapp_deliveries')->orderBy('id')->get(),
        DB::table('whatsapp_orphan_events')->orderBy('id')->get(),
    ]));
}

it('writes nothing in a dry run and counts what it would insert per source and status', function (): void {
    backfillSources();
    $outbound = OutboundMessage::query()->count();

    $this->artisan('whatsapp:backfill-log')
        ->expectsOutputToContain('Dry run, nothing is written')
        ->expectsOutputToContain('Meta cutover (first Meta row): 2026-11-02')
        ->expectsTable(['Source', 'Read', 'Already logged'], [
            ['Reminder log', 1, 0],
            ['Send audits', 4, 2],
            ['Subscription expiry deliveries', 1, 0],
        ])
        ->expectsTable(['Source', 'Status', 'Would insert'], [
            ['Reminder log', 'read', 1],
            ['Send audits', 'failed', 1],
            ['Subscription expiry deliveries', 'sent', 1],
        ])
        ->expectsOutputToContain('Twilio reminder audits skipped: 1. Orphan webhook events waiting: 1.')
        ->expectsOutputToContain('Would insert 3 row(s).')
        ->expectsTable(['Source', 'Status', 'Would insert'], [
            ['Meta outbound log', 'read', 1],
            ['Reminder audits', 'rejected', 1],
        ])
        ->expectsOutputToContain('Would insert 2 row(s). Run again with --execute to insert them.')
        ->assertSuccessful();

    expect(OutboundMessage::query()->count())->toBe($outbound)
        ->and(AppointmentReminderMessage::query()->count())->toBe(1);
});

it('inserts each missing Meta send once, never touches an existing row, and never inserts a Twilio send', function (): void {
    $sources = backfillSources();
    $outboundUpTo = (int) OutboundMessage::query()->max('id');
    $remindersUpTo = (int) AppointmentReminderMessage::query()->max('id');
    $before = backfillChecksum($outboundUpTo, $remindersUpTo);

    $this->artisan('whatsapp:backfill-log --execute')
        ->expectsOutputToContain('Inserted 3 row(s); 0 were already in the log.')
        ->expectsOutputToContain('Inserted 2 row(s); 0 were already in the log.')
        ->assertSuccessful();

    $inserted = OutboundMessage::query()->where('id', '>', $outboundUpTo)->get()->keyBy('backfill_key');
    $liveOnly = $inserted->first(fn (OutboundMessage $row): bool => $row->provider_sid === 'wamid.LIVEONLY');
    $failed = $inserted->first(fn (OutboundMessage $row): bool => str_starts_with((string) $row->backfill_key, 'audit:'));
    $expiry = $inserted->first(fn (OutboundMessage $row): bool => str_starts_with((string) $row->backfill_key, 'subexp:'));

    expect($inserted)->toHaveCount(3)
        ->and($inserted->every(static fn (OutboundMessage $row): bool => $row->provider === 'meta' && $row->isBackfill()))->toBeTrue()
        ->and($liveOnly->status)->toBe('read')
        ->and($liveOnly->context_id)->toBe($sources['liveOnly']->id)
        ->and($liveOnly->recipient_hash)->toBe(str_repeat('b', 64))
        ->and($failed->status)->toBe('failed')
        ->and($failed->provider_sid)->toBeNull()
        ->and($failed->context_id)->toBe($sources['failed']->id)
        ->and($failed->therapist_id)->toBe($sources['therapist']->id)
        ->and($failed->error_message)->toContain('not valid')
        ->and($expiry->template_key)->toBe('subscription_expiry')
        ->and($expiry->user_id)->toBe($sources['therapist']->id)
        ->and(OutboundMessage::query()->where('provider', 'twilio')->count())->toBe(1);

    $reminders = AppointmentReminderMessage::query()->where('source', 'backfill')->get()->keyBy('appointment_schedule_id');
    expect($reminders)->toHaveCount(2)
        ->and($reminders[$sources['meta']->id]->wamid)->toBe('wamid.OLD')
        ->and($reminders[$sources['meta']->id]->status)->toBe(ReminderMessageStatus::Read)
        ->and($reminders[$sources['meta']->id]->patient_name)->toBe('Rana Saleh')
        ->and($reminders[$sources['failed']->id]->status)->toBe(ReminderMessageStatus::Rejected)
        ->and($reminders->has($sources['twilio']->id))->toBeFalse()
        ->and($reminders->every(static fn (AppointmentReminderMessage $row): bool => $row->provider === 'meta' && $row->rendered_text === null && $row->recipient_phone === null))->toBeTrue()
        ->and(backfillChecksum($outboundUpTo, $remindersUpTo))->toBe($before);

    $outboundAfter = OutboundMessage::query()->count();
    $remindersAfter = AppointmentReminderMessage::query()->count();

    $this->artisan('whatsapp:backfill-log --execute')
        ->expectsOutputToContain('Inserted 0 row(s)')
        ->assertSuccessful();

    expect(OutboundMessage::query()->count())->toBe($outboundAfter)
        ->and(AppointmentReminderMessage::query()->count())->toBe($remindersAfter)
        ->and(backfillChecksum($outboundUpTo, $remindersUpTo))->toBe($before);
});

it('does not duplicate a reminder the live log already holds, nor change it', function (): void {
    $sources = backfillSources();
    $live = commandsReminderRow(['appointment_schedule_id' => $sources['meta']->id, 'wamid' => 'wamid.OLD', 'occurred_at' => Carbon::parse('2026-11-02 09:00:00'), 'patient_name' => 'Live name']);

    $this->artisan('whatsapp:backfill-log --execute')->assertSuccessful();

    expect(AppointmentReminderMessage::query()->where('appointment_schedule_id', $sources['meta']->id)->count())->toBe(1)
        ->and($live->fresh()->patient_name)->toBe('Live name')
        ->and($live->fresh()->source)->toBe('live')
        ->and(OutboundMessage::query()->where('provider_sid', 'wamid.OLD')->count())->toBe(1);
});

it('inserts nothing before the first Meta row', function (): void {
    AuditLog::query()->forceCreate(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => 1, 'new_values' => ['location_type' => 'clinic'], 'created_at' => Carbon::parse('2026-11-02 09:00:00')]);

    $this->artisan('whatsapp:backfill-log --execute')
        ->expectsOutputToContain('No Meta row in outbound_messages yet')
        ->assertSuccessful();

    expect(OutboundMessage::query()->count())->toBe(0)
        ->and(AppointmentReminderMessage::query()->count())->toBe(0);
});

it('refuses a malformed date and --dry-run with --execute', function (): void {
    $this->artisan('whatsapp:backfill-log --from=yesterday')->assertFailed();
    $this->artisan('whatsapp:backfill-log --dry-run --execute')->assertFailed();
});

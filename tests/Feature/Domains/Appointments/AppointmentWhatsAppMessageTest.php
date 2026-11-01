<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/AppointmentReminderTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
        'services.twilio.whatsapp_appointment_reminder_private_template' => 'HX9d4f143b8247ede750a24492396b45ab',
    ]);
    Queue::fake();

    $this->channel = new RecordingAppointmentReminderChannel;
    $this->app->instance(IMessageChannel::class, $this->channel);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function waClinicLocation(int $therapistProfileId, array $overrides = []): TherapistLocation
{
    return TherapistLocation::factory()->create(array_merge([
        'therapist_profile_id' => $therapistProfileId,
        'name' => 'Hamra',
        'address' => 'Hamra Street, Beirut',
        'phone' => '01 234 567',
        'maps_url' => 'https://maps.app.goo.gl/abc123',
        'is_default' => true,
    ], $overrides));
}

/**
 * Arabic half values as the builder sends them: each in a first strong isolate pair.
 *
 * @param  list<string>  $values
 * @return list<string>
 */
function waIsolated(array $values): array
{
    return array_map(fn (string $value): string => "\u{2068}{$value}\u{2069}", $values);
}

// ─── Levantine Arabic ──────────────────────────────────────────────────────

it('writes Arabic dates with Levantine month names and Western digits', function (): void {
    expect(LevantineArabicDate::date(Carbon::create(2026, 11, 5)))->toBe('5 تشرين الثاني 2026')
        ->and(LevantineArabicDate::date(Carbon::create(2026, 1, 31)))->toBe('31 كانون الثاني 2026')
        ->and(LevantineArabicDate::date(Carbon::create(2026, 8, 1)))->toBe('1 آب 2026')
        ->and(LevantineArabicDate::time(Carbon::parse('14:30')))->toBe('2:30 مساءً')
        ->and(LevantineArabicDate::time(Carbon::parse('09:05')))->toBe('9:05 صباحاً');
});

// ─── Builder ───────────────────────────────────────────────────────────────

it('builds the clinic reminder: Twilio map unchanged, Meta body with an Arabic half and two button codes', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $location = waClinicLocation((int) $profile->id);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
        'therapist_location_id' => $location->id,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);

    $message = app(AppointmentWhatsAppMessageBuilder::class)->build($appointment->fresh(), $location, 'Rana Saleh', WhatsAppTemplate::AppointmentReminder);

    expect($message->variables)->toBe([
        '1' => 'Rana Saleh',
        '2' => 'Aug 1, 2026',
        '3' => '2:30 PM',
        '4' => 'Maya Haddad',
        '5' => 'Hamra Street, Beirut — https://maps.app.goo.gl/abc123',
        '6' => '01 234 567',
    ]);

    expect($message->meta->template)->toBe(WhatsAppTemplate::AppointmentReminder)
        ->and($message->meta->language)->toBe('en')
        ->and($message->meta->bodyParameters)->toBe([
            'Rana Saleh', 'Aug 1, 2026', '2:30 PM', 'Maya Haddad', 'Hamra Street, Beirut', '01 234 567',
            ...waIsolated(['Rana Saleh', '1 آب 2026', '2:30 مساءً', 'Maya Haddad', 'Hamra Street, Beirut', '01 234 567']),
        ])
        ->and(array_keys($message->meta->buttonParameters))->toBe([0, 1]);

    $mapCode = $message->meta->buttonParameters[0];
    $contactCode = $message->meta->buttonParameters[1];

    expect($mapCode)->toMatch('/^[A-Za-z0-9_-]{22}$/')
        ->and($contactCode)->toMatch('/^[A-Za-z0-9_-]{22}$/')
        ->and($mapCode)->not->toBe($contactCode)
        ->and($mapCode)->not->toContain((string) $appointment->id);

    $stored = AppointmentLinkCode::query()->where('appointment_schedule_id', $appointment->id)->get()->keyBy(fn ($row) => $row->purpose->value);
    expect($stored)->toHaveCount(2)
        ->and($stored['map']->code_hash)->toBe(AppointmentLinkCodeService::hash($mapCode))
        ->and($stored['map']->therapist_location_id)->toBe($location->id)
        ->and($stored['map']->expires_at->toDateString())->toBe('2026-08-08');
});

it('gives the same codes when the message is built again, so a retry carries the same links', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $location = waClinicLocation((int) $profile->id);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), ['therapist_location_id' => $location->id]);
    $builder = app(AppointmentWhatsAppMessageBuilder::class);

    $first = $builder->build($appointment, $location, 'Rana', WhatsAppTemplate::AppointmentReminder);
    $second = $builder->build($appointment, $location, 'Rana', WhatsAppTemplate::BookingConfirmed);

    expect($second->meta->buttonParameters)->toBe($first->meta->buttonParameters)
        ->and($second->meta->template)->toBe(WhatsAppTemplate::BookingConfirmed)
        ->and(AppointmentLinkCode::query()->count())->toBe(2);
});

it('builds the private reminder with ten parameters and one contact button', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $location = waClinicLocation((int) $profile->id);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    $message = app(AppointmentWhatsAppMessageBuilder::class)->build($appointment, $location, 'Rana Saleh', WhatsAppTemplate::AppointmentReminderPrivate);

    expect($message->variables['5'])->toBe('+961 70 999 999')
        ->and($message->variables)->not->toHaveKey('6')
        ->and($message->meta->bodyParameters)->toBe([
            'Rana Saleh', 'Aug 1, 2026', '2:30 PM', 'Maya Haddad', '+961 70 999 999',
            ...waIsolated(['Rana Saleh', '1 آب 2026', '2:30 مساءً', 'Maya Haddad', '+961 70 999 999']),
        ])
        ->and(array_keys($message->meta->buttonParameters))->toBe([0])
        ->and(AppointmentLinkCode::query()->sole()->purpose)->toBe(AppointmentLinkPurpose::Contact);
});

it('uses Arabic fallbacks in the Arabic half when the clinic has no address or phone', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $therapist->forceFill(['phone' => null])->saveQuietly();
    $location = waClinicLocation((int) $profile->id, ['address' => null, 'phone' => null, 'maps_url' => null]);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), ['therapist_location_id' => $location->id]);

    $body = app(AppointmentWhatsAppMessageBuilder::class)->build($appointment->fresh(), $location, 'Rana', WhatsAppTemplate::AppointmentReminder)->meta->bodyParameters;

    expect([$body[4], $body[5], $body[10], $body[11]])->toBe(['Clinic location', 'Contact your clinic', ...waIsolated(['موقع العيادة', 'تواصل مع عيادتك'])]);
});

it('isolates every Arabic half parameter and none of the English half, for all three appointment templates', function (WhatsAppTemplate $template, int $half): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170222222'])->save();
    $location = waClinicLocation((int) $profile->id, ['address' => '123 Hamra Street, Beirut', 'phone' => '+96170222222']);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), ['therapist_location_id' => $location->id]);

    $body = app(AppointmentWhatsAppMessageBuilder::class)->build($appointment->fresh(), $location, 'Rana', $template)->meta->bodyParameters;

    expect($body)->toHaveCount($half * 2);

    foreach (array_slice($body, 0, $half) as $english) {
        expect($english)->not->toContain("\u{2068}")->not->toContain("\u{2069}");
    }

    foreach (array_slice($body, $half) as $arabic) {
        expect($arabic)->toStartWith("\u{2068}")->toEndWith("\u{2069}")
            ->and(mb_substr_count($arabic, "\u{2068}"))->toBe(1);
    }

    expect($body)->toContain("\u{2068}+961 70 222 222\u{2069}");

    if ($template !== WhatsAppTemplate::AppointmentReminderPrivate) {
        expect($body)->toContain("\u{2068}123 Hamra Street, Beirut\u{2069}");
    }
})->with([
    'clinic reminder' => [WhatsAppTemplate::AppointmentReminder, 6],
    'booking confirmed' => [WhatsAppTemplate::BookingConfirmed, 6],
    'private reminder' => [WhatsAppTemplate::AppointmentReminderPrivate, 5],
]);

// ─── Reminder send under Meta ──────────────────────────────────────────────

it('sends reminders under Meta without a Twilio SID and audits the Meta body, never the codes', function (): void {
    config([
        'services.whatsapp_provider' => 'meta',
        'services.twilio.whatsapp_appointment_reminder_template' => '',
    ]);
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $location = waClinicLocation((int) $profile->id);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
        'reminder_job_id' => $jobId,
        'therapist_location_id' => $location->id,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages)->toHaveCount(1);
    $sent = $this->channel->messages[0];
    expect($sent->template?->template)->toBe(WhatsAppTemplate::AppointmentReminder)
        ->and($sent->context?->type)->toBe(MessageContext::APPOINTMENT)
        ->and($sent->context?->id)->toBe($appointment->id)
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull();

    $audit = AuditLog::query()->where('action', 'reminder.sent')->sole()->new_values;
    $codes = array_values($sent->template->buttonParameters);

    expect($audit['template'])->toBe('appointment_reminder')
        ->and($audit['content_sid'])->toBeNull()
        ->and($audit['content_variables'])->toHaveCount(12)
        ->and($audit['content_variables']['2'])->toBe('Aug 1, 2026')
        ->and($audit['content_variables']['8'])->toBe('1 آب 2026')
        ->and($audit['content_variables']['1'])->toBe(LogRedactor::maskContact('Rana Saleh'))
        ->and(json_encode($audit, JSON_UNESCAPED_UNICODE))->not->toContain($codes[0])->not->toContain($codes[1]);
});

it('labels a Meta rejection as provider rejected in the final failure audit', function (): void {
    config(['services.whatsapp_provider' => 'meta']);
    [$therapist] = reminderTherapist();
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);
    $failure = new App\Domains\Automation\Exceptions\MessageDeliveryException(
        'WhatsApp delivery failed: Meta Graph API error 131026',
        131026,
        new App\Domains\Automation\Exceptions\MetaWhatsAppApiException('Meta Graph API error 131026', 131026),
    );

    app(AppointmentReminderService::class)->recordFinalFailure($appointment->id, $jobId, $failure, 3);

    $audit = AuditLog::query()->where('action', 'reminder.failed_final')->sole()->new_values;
    expect($audit['failure_reason'])->toBe('provider_rejected')
        ->and($audit['template'])->toBe('appointment_reminder')
        ->and($audit['content_sid'])->toBeNull();
});

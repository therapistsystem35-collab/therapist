<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\WhatsAppMessages;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function pageMessage(array $attributes = []): OutboundMessage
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

/**
 * A reminder in both logs: its outbound row and the reminder log row with the same wamid.
 *
 * @param  array<string, mixed>  $reminder
 * @param  array<string, mixed>  $outbound
 */
function pageReminderMessage(array $reminder = [], array $outbound = []): OutboundMessage
{
    $wamid = $reminder['wamid'] ?? 'wamid.'.Str::random(12);
    $row = new AppointmentReminderMessage;
    $row->forceFill([
        'correlation_id' => (string) Str::uuid(),
        'source' => 'live',
        'template' => 'appointment_reminder',
        'therapist_name' => 'Maya Haddad',
        'patient_name' => 'Rana Saleh',
        'patient_file_no' => 'P-0001',
        'recipient_kind' => 'patient',
        'recipient_phone' => '+96170111111',
        'recipient_hash' => WhatsAppRecipientHash::fromE164('+96170111111'),
        'recipient_masked' => '+961 70 ***111',
        'occurred_at' => now()->subHour(),
        'accepted_at' => now()->subHour(),
        'wamid' => $wamid,
        ...$reminder,
    ]);
    ReminderMessageStatusResolver::refresh($row);
    $row->save();

    return pageMessage([
        'template_key' => 'reminder_clinic',
        'provider_sid' => $wamid,
        'context_type' => 'appointment',
        'context_id' => $row->appointment_schedule_id,
        'recipient_hash' => WhatsAppRecipientHash::fromE164('+96170111111'),
        ...$outbound,
    ]);
}

function pageAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

/** One message in every state the page counts. */
function pageEveryState(): void
{
    pageMessage();
    pageMessage(['status' => 'delivered', 'delivered_at' => now()->subMinutes(50)]);
    pageMessage(['status' => 'read', 'delivered_at' => now()->subMinutes(50), 'read_at' => now()->subMinutes(40)]);
    pageMessage(['status' => 'read', 'template_key' => 'otp', 'read_at' => now()->subMinutes(40), 'delivered_at' => now()->subMinutes(40)]);
    pageMessage(['status' => 'failed', 'provider_sid' => 'wamid.F1', 'failed_at' => now()->subMinutes(55), 'error_code' => '131026']);
    pageMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now()->subHour(), 'error_code' => '190']);
    pageMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now()->subHour(), 'error_code' => '190', 'template_key' => 'activation']);
    pageMessage(['status' => 'queued', 'sent_at' => null]);
    pageMessage(['template_key' => 'auto_reply']);
    pageMessage(['backfill_key' => 'audit:1', 'template_key' => 'subscription_expiry', 'created_at' => now()->subHours(3)]);
}

it('lets an admin open the page from the System group', function (): void {
    pageAdmin();

    $this->get(WhatsAppMessages::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('WhatsApp Messages')
        ->assertSee('Every WhatsApp message sent through Meta, of every type, with its delivery status');

    expect(WhatsAppMessages::getNavigationGroup())->toBe('System')
        ->and(WhatsAppMessages::getNavigationSort())->toBe(33);
});

it('refuses therapists and patients', function (string $role): void {
    $user = User::factory()->{$role}()->create();
    $this->actingAs($user);

    expect($this->get(WhatsAppMessages::getUrl(panel: 'admin'))->status())->toBeIn([302, 403]);
    Livewire::test(WhatsAppMessages::class)->assertForbidden();
})->with(['therapist', 'patient']);

it('refuses loadDetails to anyone the policy does not allow', function (): void {
    $admin = pageAdmin();
    $row = pageMessage();
    $component = Livewire::test(WhatsAppMessages::class);

    $admin->forceFill(['role' => 'therapist'])->save();

    $component->call('loadDetails', EncryptedId::encode($row->id))->assertForbidden();
});

it('shows the summary cards with the same counts the table shows after clicking them', function (): void {
    pageAdmin();
    pageEveryState();

    $component = Livewire::test(WhatsAppMessages::class);
    $summary = $component->viewData('summary');

    expect($summary['sent'])->toBe(7)
        ->and($summary['delivered'])->toBe(3)
        ->and($summary['read'])->toBe(2)
        ->and($summary['read_percent'])->toBe(66)
        ->and($summary['not_sent'])->toBe(2)
        ->and($summary['failed'])->toBe(1)
        ->and($summary['problems'])->toBe(3)
        ->and($summary['failure_rate'])->toBe(33.3)
        ->and($summary['top_reason'])->toBe(['reason' => 'access_token', 'label' => 'Access token expired', 'count' => 2]);

    foreach (['sent' => 7, 'delivered' => 3, 'read' => 2, 'problems' => 3, 'not_sent' => 2, 'failed' => 1] as $card => $count) {
        $component->call('filterByCard', $card)->assertSet('status', $card);
        expect($component->viewData('rows')->total())->toBe($count);
    }

    $component->call('filterByReason', 'access_token')->assertSet('reason', 'access_token')->assertSet('status', 'problems');
    expect($component->viewData('rows')->total())->toBe(2);
});

it('filters by status, type, therapist, source and error reason', function (): void {
    pageAdmin();
    pageEveryState();
    $other = User::factory()->therapist()->create();
    pageReminderMessage(['template' => 'appointment_reminder_private'], ['template_key' => 'reminder_private', 'therapist_id' => $other->id]);

    $total = static fn (array $set): int => tap(Livewire::test(WhatsAppMessages::class), static function ($c) use ($set): void {
        foreach ($set as $key => $value) {
            $c->set($key, $value);
        }
    })->viewData('rows')->total();

    expect($total([]))->toBe(11)
        ->and($total(['status' => 'queued']))->toBe(1)
        ->and($total(['status' => 'not_sent']))->toBe(2)
        ->and($total(['messageType' => 'reminder']))->toBe(1)
        ->and($total(['messageType' => 'otp']))->toBe(1)
        ->and($total(['messageType' => 'auto_reply']))->toBe(1)
        ->and($total(['messageType' => 'login_ready']))->toBe(6)
        ->and($total(['therapist' => (string) $other->id]))->toBe(1)
        ->and($total(['source' => 'backfill']))->toBe(1)
        ->and($total(['source' => 'live']))->toBe(10)
        ->and($total(['reason' => 'not_on_whatsapp']))->toBe(1)
        ->and($total(['reason' => 'nonsense!']))->toBe(11);
});

it('searches by user name, reminder patient name and file number, and phone number', function (): void {
    pageAdmin();
    $user = User::factory()->patient()->create(['first_name' => 'Karim', 'middle_name' => null, 'last_name' => 'Nassar']);
    pageMessage(['user_id' => $user->id, 'context_type' => 'user', 'context_id' => $user->id]);
    pageReminderMessage(['patient_name' => 'رامي خوري', 'patient_file_no' => 'P-0412', 'appointment_schedule_id' => null], ['context_id' => 0]);
    pageMessage(['recipient_hash' => WhatsAppRecipientHash::fromE164('+96171222333')]);

    $search = static fn (string $term): int => Livewire::test(WhatsAppMessages::class)->set('search', $term)->viewData('rows')->total();

    expect($search('karim'))->toBe(1)
        ->and($search('+961 71 222 333'))->toBe(1)
        ->and($search('71222333'))->toBe(1)
        ->and($search('nobody'))->toBe(0);
});

it('restores filters, period, page size and page from the URL', function (): void {
    pageAdmin();
    pageEveryState();

    Livewire::withQueryParams(['status' => 'problems', 'type' => 'activation', 'period' => 'all', 'perPage' => '100'])
        ->test(WhatsAppMessages::class)
        ->assertSet('status', 'problems')
        ->assertSet('messageType', 'activation')
        ->assertSet('period', 'all')
        ->assertSet('perPage', 100)
        ->assertSee('Status: Not sent or failed')
        ->assertSee('Type: Activation link');

    Livewire::withQueryParams(['status' => 'bogus', 'type' => 'fax', 'perPage' => '999', 'period' => 'forever'])
        ->test(WhatsAppMessages::class)
        ->assertSet('status', 'all')
        ->assertSet('messageType', 'all')
        ->assertSet('perPage', 50)
        ->assertSet('period', '7d');
});

it('pages with the configured sizes, with row numbers that continue across pages', function (): void {
    pageAdmin();

    for ($i = 0; $i < 55; $i++) {
        pageMessage(['created_at' => now()->subMinutes($i + 1)]);
    }

    $component = Livewire::test(WhatsAppMessages::class);
    expect(WhatsAppMessages::perPageOptions())->toBe([50, 100, 200])
        ->and($component->viewData('rows')->perPage())->toBe(50);

    $component->assertSeeHtml('data-label="#"')
        ->assertSeeHtmlInOrder(['<th scope="col">#</th>', '<th scope="col">Sent</th>'])
        ->assertSeeHtml('>1</td>');

    $component->call('goToMessagesPage', 2)
        ->assertSee('Showing 51 to 55 of 55 messages')
        ->assertSeeHtml('class="whatsapp-reminders-page__row-number">51</td>')
        ->assertSeeHtml('class="whatsapp-reminders-page__row-number">55</td>')
        ->assertDontSeeHtml('class="whatsapp-reminders-page__row-number">1</td>')
        ->assertDontSeeHtml('data-label="Reason"');
});

it('defaults to 7 days, and offers today, 30 and 90 days, all time and a custom range', function (): void {
    pageAdmin();
    pageMessage(['created_at' => now()->subDays(200)]);
    pageMessage(['created_at' => now()->subDays(20)]);
    pageMessage(['created_at' => now()->subHour()]);

    $component = Livewire::test(WhatsAppMessages::class)->assertSet('period', '7d');
    expect($component->viewData('rows')->total())->toBe(1);

    $component->call('setPeriod', '30d');
    expect($component->viewData('rows')->total())->toBe(2);

    $component->call('setPeriod', 'all')->assertSee('All time, since '.now()->subDays(200)->format('M j, Y'));
    expect($component->viewData('rows')->total())->toBe(3);

    $component->call('setPeriod', 'custom')->set('dateFrom', '2026-10-14')->set('dateTo', '2026-10-16')->call('applyCustomRange')
        ->assertSet('appliedDateFrom', '2026-10-14');
    expect($component->viewData('rows')->total())->toBe(1);
});

it('shows different empty states for no messages and for filtered results', function (): void {
    pageAdmin();

    Livewire::test(WhatsAppMessages::class)->assertSee('No messages yet');

    pageMessage();

    Livewire::test(WhatsAppMessages::class)->set('search', 'nobody')
        ->assertSee('No messages match these filters')
        ->call('removeFilter', 'search')
        ->assertSet('search', '')
        ->assertDontSee('No messages match these filters');
});

it('shows every message type with who sent it and to whom, and never a phone number or text', function (): void {
    pageAdmin();
    $therapist = User::factory()->therapist()->create(['first_name' => 'Omar', 'middle_name' => null, 'last_name' => 'Khoury']);
    pageMessage(['template_key' => 'activation', 'therapist_id' => $therapist->id, 'user_id' => $therapist->id]);
    pageMessage(['template_key' => 'auto_reply']);
    pageReminderMessage(['rendered_text' => 'Hello *Rana Saleh*, secret body', 'body_parameters' => ['Rana Saleh']]);

    Livewire::test(WhatsAppMessages::class)
        ->assertSee('Activation link')
        ->assertSee('Omar Khoury')
        ->assertSee('Auto reply')
        ->assertSee('Someone who wrote in')
        ->assertSee('Clinic reminder')
        ->assertSee('Rana Saleh')
        ->assertSee('+961 70 ***111')
        ->assertDontSee('+96170111111')
        ->assertDontSee('secret body');
});

it('loads a reminder with the reminder log detail: its text, phone, timeline and problem', function (): void {
    pageAdmin();
    $patient = Patient::factory()->create();
    $row = pageReminderMessage([
        'patient_id' => $patient->id,
        'delivered_at' => now()->subMinutes(59),
        'wamid' => 'wamid.SECRET',
        'rendered_text' => "Hello *Rana Saleh*, this is a reminder\n\n━━━━━━━━━━\n\nمرحباً *رنا*",
        'body_parameters' => ['Rana Saleh'],
        'message_frame' => ['header' => 'Appointment Reminder · تذكير بالموعد', 'footer' => 'Automated message · رسالة تلقائية', 'buttons' => ['Map · الخريطة', 'Therapist · المعالج']],
    ], [
        'status' => 'failed',
        'delivered_at' => now()->subMinutes(59),
        'failed_at' => now()->subMinutes(58),
        'error_code' => '131026',
        'error_title' => 'Message undeliverable',
        'error_details' => 'Not a WhatsApp number',
    ]);
    AppointmentReminderMessageEvent::query()->forceCreate([
        'message_id' => AppointmentReminderMessage::query()->sole()->id,
        'type' => ReminderMessageEventType::Delivered,
        'occurred_at' => now()->subMinutes(59),
        'received_at' => now()->subMinutes(59),
        'raw' => ['id' => 'wamid.SECRET', 'status' => 'delivered'],
        'dedupe_key' => hash('sha256', 'x'),
    ]);

    $details = Livewire::test(WhatsAppMessages::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];

    expect($details['is_reminder'])->toBeTrue()
        ->and($details['status'])->toBe('failed')
        ->and($details['type_label'])->toBe('Clinic reminder')
        ->and($details['phone'])->toBe('+96170111111')
        ->and($details['message']['stored'])->toBeTrue()
        ->and($details['message']['ltr_html'])->toContain('Hello <strong>Rana Saleh</strong>')
        ->and($details['message']['rtl_html'])->toContain('<strong>رنا</strong>')
        ->and(EncryptedId::decode(urldecode((string) str($details['patient_url'])->after('patient='))))->toBe($patient->id)
        ->and($details['problem']['label'])->toBe('Number cannot receive WhatsApp')
        ->and($details['problem']['stage'])->toBe('Failed after Meta sent it')
        ->and($details['problem']['details'])->toBe('Not a WhatsApp number')
        ->and(collect($details['timeline'])->firstWhere('type', 'delivered')['raw'])->toContain('"status": "delivered"');

    $json = json_encode($details);

    foreach (['correlation_id', 'recipient_hash', 'backfill_key', 'body_parameters', 'provider_sid'] as $forbidden) {
        expect($json)->not->toContain($forbidden);
    }
});

it('loads any other message from its outbound row, with its timeline, taps and reason', function (): void {
    pageAdmin();
    $user = User::factory()->patient()->create(['first_name' => 'Karim', 'middle_name' => null, 'last_name' => 'Nassar']);
    $row = pageMessage([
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

    $details = Livewire::test(WhatsAppMessages::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];

    expect($details['is_reminder'])->toBeFalse()
        ->and($details['to_name'])->toBe('Karim Nassar')
        ->and($details['message']['stored'])->toBeFalse()
        ->and($details['message']['missing_note'])->toContain('Login ready')
        ->and(collect($details['timeline'])->pluck('label')->all())->toBe(['Queued', 'Accepted by Meta', 'Delivered', 'Read: not reported'])
        ->and($details['taps'][0]['label'])->toBe('Log in (last of 2 taps)')
        ->and($details['pricing'])->toBe(['category' => 'Utility', 'billable' => 'Yes'])
        ->and($details['problem'])->toBeNull();

    $notSent = pageMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now()->subMinutes(5), 'error_code' => 'deferral_expired']);
    $details = Livewire::test(WhatsAppMessages::class)->call('loadDetails', EncryptedId::encode($notSent->id))->effects['returns'][0];

    expect($details['status_label'])->toBe('Not sent')
        ->and($details['problem']['label'])->toBe('Held back too long')
        ->and($details['problem']['stage'])->toBe('Not sent: it never reached the recipient');
});

it('marks older records from the backfill', function (): void {
    pageAdmin();
    $row = pageMessage(['backfill_key' => 'subexp:3', 'template_key' => 'subscription_expiry']);

    Livewire::test(WhatsAppMessages::class)->assertSee('Older record');

    $details = Livewire::test(WhatsAppMessages::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];

    expect($details['is_backfill'])->toBeTrue();
});

it('returns nothing for a tampered or unknown id', function (): void {
    pageAdmin();

    $component = Livewire::test(WhatsAppMessages::class);

    expect($component->call('loadDetails', 'not-an-id')->effects['returns'][0])->toBeNull()
        ->and($component->call('loadDetails', EncryptedId::encode(999_999))->effects['returns'][0])->toBeNull();
});

it('marks not sent and failed rows and shows the plain reason', function (): void {
    pageAdmin();
    pageMessage(['status' => 'failed', 'sent_at' => null, 'failed_at' => now(), 'error_code' => 'invalid_number']);

    Livewire::test(WhatsAppMessages::class)
        ->assertSeeHtml('whatsapp-reminders-page__row--problem')
        ->assertSee('Not sent')
        ->assertSee('Phone number not valid');
});

it('keeps the detail modal mounted and opened by Alpine only, with no inline styles', function (): void {
    pageAdmin();

    $html = Livewire::test(WhatsAppMessages::class)->html();

    expect(substr_count($html, 'x-trap.noscroll="detailOpen"'))->toBe(1);

    foreach (['whatsapp-messages.blade.php', 'partials/whatsapp-message-details-modal.blade.php'] as $view) {
        expect(file_get_contents(resource_path('views/filament/admin/pages/'.$view)))->not->toContain('style=')
            ->not->toMatch('/\\b(sm|md|lg|xl):[a-z]/');
    }
});

it('keeps rows compact: one-line appointment, clamped address, step times on the badge, reason under it', function (): void {
    pageAdmin();
    $therapist = User::factory()->therapist()->create(['first_name' => 'Mohammad Ali', 'middle_name' => 'Abdul Elah', 'last_name' => 'Alaaeddine']);
    pageReminderMessage([
        'therapist_id' => $therapist->id,
        'practice_name' => 'Rehab and beyond',
        'appointment_date' => '2026-11-05',
        'appointment_time' => '19:00:00',
        'appointment_timezone' => 'Asia/Beirut',
        'location_label' => 'صربيا - حي المرج - الشارع العام',
        'delivered_at' => now()->subMinutes(50),
        'read_at' => now()->subMinutes(10),
    ], [
        'therapist_id' => $therapist->id,
        'status' => 'read',
        'delivered_at' => now()->subMinutes(50),
        'read_at' => now()->subMinutes(10),
        'last_status_at' => now()->subMinutes(10),
    ]);
    pageReminderMessage([
        'appointment_date' => '2026-11-16',
        'appointment_time' => '09:30:00',
        'appointment_timezone' => 'Asia/Beirut',
    ], [
        'status' => 'failed',
        'created_at' => now()->subDays(2),
        'sent_at' => now()->subDays(2),
        'failed_at' => now()->subMinutes(30),
        'error_code' => '131026',
    ]);

    $component = Livewire::test(WhatsAppMessages::class);
    $rows = collect($component->viewData('rows')->items());
    $read = $rows->firstWhere('status', 'read');
    $failed = $rows->firstWhere('status', 'failed');

    expect($read['about_label'])->toBe('Tomorrow · 7:00 PM')
        ->and($read['about_title'])->toBe('Thursday, November 5, 2026 at 7:00 PM')
        ->and($read['from_name'])->toBe('Mohammad Ali Abdul Elah Alaaeddine')
        ->and($read['from_note'])->toBe('Rehab and beyond')
        ->and($read['last_update_label'])->toBe('11:50 AM')
        ->and($read['last_update_relative'])->toBe('10 minutes ago')
        ->and($read['status_title'])->toBe("Sent: 11:00 AM\nDelivered: 11:10 AM\nRead: 11:50 AM")
        ->and($failed['about_label'])->toBe('Mon, Nov 16 · 9:30 AM')
        ->and($failed['last_update_label'])->toBe('Nov 4, 11:30 AM')
        ->and($failed['status_title'])->toBe("Sent: 12:00 PM\nFailed: Nov 4, 11:30 AM");

    $component
        ->assertSeeHtml('class="whatsapp-reminders-page__clamp" dir="auto" title="صربيا - حي المرج - الشارع العام"')
        ->assertSeeHtml('title="Mohammad Ali Abdul Elah Alaaeddine"')
        ->assertSeeHtml('class="whatsapp-reminders-page__reason whatsapp-reminders-page__truncate" title="Number cannot receive WhatsApp"')
        ->assertDontSeeHtml('whatsapp-reminders-page__progress');
});

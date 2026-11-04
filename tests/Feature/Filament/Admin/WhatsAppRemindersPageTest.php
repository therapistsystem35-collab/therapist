<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\WhatsAppReminders;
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
function pageReminder(array $attributes = []): AppointmentReminderMessage
{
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
        'queued_at' => now()->subHour(),
        'deferrals' => 0,
        ...$attributes,
    ]);
    ReminderMessageStatusResolver::refresh($row);
    $row->save();

    return $row;
}

function pageAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

/** One reminder in every state the page counts. */
function pageEveryState(): void
{
    pageReminder(['accepted_at' => now()->subHour()]);
    pageReminder(['accepted_at' => now()->subHour(), 'delivered_at' => now()->subMinutes(50)]);
    pageReminder(['accepted_at' => now()->subHour(), 'delivered_at' => now()->subMinutes(50), 'read_at' => now()->subMinutes(40)]);
    pageReminder(['accepted_at' => now()->subHour(), 'read_at' => now()->subMinutes(40)]);
    pageReminder(['accepted_at' => now()->subHour(), 'failed_at' => now()->subMinutes(55), 'error_code' => '131026']);
    pageReminder(['rejected_at' => now()->subHour(), 'error_code' => '190']);
    pageReminder(['rejected_at' => now()->subHour(), 'error_code' => '190']);
    pageReminder(['deferrals' => 2]);
    pageReminder([]);
    pageReminder(['closed_at' => now()->subMinutes(30), 'closed_reason' => 'opted_out']);
    pageReminder(['source' => 'backfill', 'backfill_key' => 'audit:1', 'accepted_at' => now()->subHours(3), 'recipient_phone' => null, 'recipient_masked' => null]);
}

it('lets an admin open the page from the System group', function (): void {
    pageAdmin();

    $this->get(WhatsAppReminders::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('WhatsApp Reminders')
        ->assertSee('Every appointment reminder sent on WhatsApp, with its delivery status');

    expect(WhatsAppReminders::getNavigationGroup())->toBe('System')
        ->and(WhatsAppReminders::getNavigationSort())->toBe(33);
});

it('refuses therapists and patients', function (string $role): void {
    $user = User::factory()->{$role}()->create();
    $this->actingAs($user);

    // The panel turns them away (403, or a redirect to their own panel); the page refuses them too.
    expect($this->get(WhatsAppReminders::getUrl(panel: 'admin'))->status())->toBeIn([302, 403]);
    Livewire::test(WhatsAppReminders::class)->assertForbidden();
})->with(['therapist', 'patient']);

it('refuses loadDetails to anyone the policy does not allow', function (): void {
    $admin = pageAdmin();
    $row = pageReminder(['accepted_at' => now()]);
    $component = Livewire::test(WhatsAppReminders::class);

    $admin->forceFill(['role' => 'therapist'])->save();

    $component->call('loadDetails', EncryptedId::encode($row->id))->assertForbidden();
});

it('shows the summary cards with the same counts the table shows after clicking them', function (): void {
    pageAdmin();
    pageEveryState();

    $component = Livewire::test(WhatsAppReminders::class);
    $summary = $component->viewData('summary');

    expect($summary['sent'])->toBe(6)
        ->and($summary['delivered'])->toBe(3)
        ->and($summary['read'])->toBe(2)
        ->and($summary['read_percent'])->toBe(66)
        ->and($summary['rejected'])->toBe(2)
        ->and($summary['failed'])->toBe(1)
        ->and($summary['problems'])->toBe(3)
        ->and($summary['failure_rate'])->toBe(37.5)
        ->and($summary['top_reason'])->toBe(['reason' => 'access_token', 'label' => 'Access token expired', 'count' => 2]);

    foreach (['sent' => 6, 'delivered' => 3, 'read' => 2, 'problems' => 3, 'rejected' => 2, 'failed' => 1] as $card => $count) {
        $component->call('filterByCard', $card)->assertSet('status', $card);
        expect($component->viewData('rows')->total())->toBe($count);
    }

    $component->call('filterByReason', 'access_token')->assertSet('reason', 'access_token')->assertSet('status', 'problems');
    expect($component->viewData('rows')->total())->toBe(2);
});

it('filters by status, template, therapist, source and error reason', function (): void {
    pageAdmin();
    pageEveryState();
    $other = User::factory()->therapist()->create();
    pageReminder(['therapist_id' => $other->id, 'therapist_name' => 'Omar Khoury', 'template' => 'appointment_reminder_private', 'accepted_at' => now()]);

    $total = static fn (array $set): int => tap(Livewire::test(WhatsAppReminders::class), static function ($c) use ($set): void {
        foreach ($set as $key => $value) {
            $c->set($key, $value);
        }
    })->viewData('rows')->total();

    expect($total([]))->toBe(12)
        ->and($total(['status' => 'queued']))->toBe(1)
        ->and($total(['status' => 'delayed']))->toBe(1)
        ->and($total(['status' => 'not_sent']))->toBe(1)
        ->and($total(['template' => 'private']))->toBe(1)
        ->and($total(['therapist' => (string) $other->id]))->toBe(1)
        ->and($total(['source' => 'backfill']))->toBe(1)
        ->and($total(['source' => 'live']))->toBe(11)
        ->and($total(['reason' => 'not_on_whatsapp']))->toBe(1)
        ->and($total(['reason' => 'nonsense!']))->toBe(12);
});

it('searches by patient name, file number and phone number', function (): void {
    pageAdmin();
    pageReminder(['patient_name' => 'Rana Saleh', 'patient_file_no' => 'P-0001']);
    pageReminder(['patient_name' => 'رامي خوري', 'patient_file_no' => 'P-0412', 'recipient_phone' => '+96171222333', 'recipient_hash' => WhatsAppRecipientHash::fromE164('+96171222333')]);

    $search = static fn (string $term): int => Livewire::test(WhatsAppReminders::class)->set('search', $term)->viewData('rows')->total();

    expect($search('rana'))->toBe(1)
        ->and($search('رامي'))->toBe(1)
        ->and($search('P-0412'))->toBe(1)
        ->and($search('+961 71 222 333'))->toBe(1)
        ->and($search('71222333'))->toBe(1)
        ->and($search('nobody'))->toBe(0);
});

it('restores filters, period, page size and page from the URL', function (): void {
    pageAdmin();
    pageEveryState();

    Livewire::withQueryParams(['status' => 'problems', 'template' => 'clinic', 'period' => '30d', 'perPage' => '100'])
        ->test(WhatsAppReminders::class)
        ->assertSet('status', 'problems')
        ->assertSet('template', 'clinic')
        ->assertSet('period', '30d')
        ->assertSet('perPage', 100)
        ->assertSee('Status: Rejected or failed');

    Livewire::withQueryParams(['status' => 'bogus', 'perPage' => '999', 'period' => 'forever'])
        ->test(WhatsAppReminders::class)
        ->assertSet('status', 'all')
        ->assertSet('perPage', 50)
        ->assertSet('period', '7d');
});

it('pages with the configured sizes and numbers rows from the page offset', function (): void {
    pageAdmin();

    for ($i = 0; $i < 55; $i++) {
        pageReminder(['accepted_at' => now(), 'occurred_at' => now()->subMinutes($i + 1)]);
    }

    $component = Livewire::test(WhatsAppReminders::class);
    expect(WhatsAppReminders::perPageOptions())->toBe([50, 100, 200])
        ->and($component->viewData('rows')->perPage())->toBe(50);

    $component->call('goToRemindersPage', 2)
        ->assertSee('Showing 51 to 55 of 55 reminders')
        ->assertSeeHtml('data-label="#" class="whatsapp-reminders-page__row-number">51</td>');
});

it('uses period pills and an applied custom range', function (): void {
    pageAdmin();
    pageReminder(['occurred_at' => now()->subDays(20), 'accepted_at' => now()->subDays(20)]);
    pageReminder(['occurred_at' => now()->subHour(), 'accepted_at' => now()->subHour()]);

    $component = Livewire::test(WhatsAppReminders::class);
    expect($component->viewData('rows')->total())->toBe(1);

    $component->call('setPeriod', '30d');
    expect($component->viewData('rows')->total())->toBe(2);

    $component->call('setPeriod', 'custom')->set('dateFrom', '2026-10-14')->set('dateTo', '2026-10-16')->call('applyCustomRange')
        ->assertSet('appliedDateFrom', '2026-10-14');
    expect($component->viewData('rows')->total())->toBe(1);
});

it('shows different empty states for no reminders and for filtered results', function (): void {
    pageAdmin();

    Livewire::test(WhatsAppReminders::class)->assertSee('No reminders yet');

    pageReminder(['accepted_at' => now()]);

    Livewire::test(WhatsAppReminders::class)->set('search', 'nobody')
        ->assertSee('No reminders match these filters')
        ->call('removeFilter', 'search')
        ->assertSet('search', '')
        ->assertDontSee('No reminders match these filters');
});

it('never puts a phone number or message text in the list', function (): void {
    pageAdmin();
    pageReminder(['accepted_at' => now(), 'rendered_text' => 'Hello *Rana Saleh*, secret body', 'body_parameters' => ['Rana Saleh']]);

    Livewire::test(WhatsAppReminders::class)
        ->assertDontSee('+96170111111')
        ->assertDontSee('secret body')
        ->assertSee('+961 70 ***111');
});

it('loads one reminder with its message, links, timeline and problem, and nothing it must not show', function (): void {
    pageAdmin();
    $patient = Patient::factory()->create();
    $row = pageReminder([
        'patient_id' => $patient->id,
        'accepted_at' => now()->subHour(),
        'delivered_at' => now()->subMinutes(59),
        'failed_at' => now()->subMinutes(58),
        'error_code' => '131026',
        'error_title' => 'Message undeliverable',
        'error_details' => 'Not a WhatsApp number',
        'wamid' => 'wamid.SECRET',
        'rendered_text' => "Hello *Rana Saleh*, this is a reminder\n\n━━━━━━━━━━\n\nمرحباً *رنا*",
        'body_parameters' => ['Rana Saleh'],
        'message_frame' => ['header' => 'Appointment Reminder · تذكير بالموعد', 'footer' => 'Automated message · رسالة تلقائية', 'buttons' => ['Map · الخريطة', 'Therapist · المعالج']],
        'pricing_category' => 'utility',
        'billable' => true,
    ]);
    AppointmentReminderMessageEvent::query()->forceCreate([
        'message_id' => $row->id,
        'type' => ReminderMessageEventType::Delivered,
        'occurred_at' => now()->subMinutes(59),
        'received_at' => now()->subMinutes(59),
        'raw' => ['id' => 'wamid.SECRET', 'status' => 'delivered'],
        'dedupe_key' => hash('sha256', 'x'),
    ]);

    $details = Livewire::test(WhatsAppReminders::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];

    expect($details['phone'])->toBe('+96170111111')
        ->and($details['message']['stored'])->toBeTrue()
        ->and($details['message']['ltr_html'])->toContain('Hello <strong>Rana Saleh</strong>')
        ->and($details['message']['rtl_html'])->toContain('<strong>رنا</strong>')
        ->and($details['message']['buttons'])->toBe(['Map · الخريطة', 'Therapist · المعالج'])
        ->and(EncryptedId::decode(urldecode((string) str($details['patient_url'])->after('patient='))))->toBe($patient->id)
        ->and($details['problem']['label'])->toBe('Number cannot receive WhatsApp')
        ->and($details['problem']['details'])->toBe('Not a WhatsApp number')
        ->and($details['pricing'])->toBe(['category' => 'Utility', 'billable' => 'Yes', 'model' => null])
        ->and(collect($details['timeline'])->pluck('label')->all())->toContain('Delivered')
        ->and(collect($details['timeline'])->firstWhere('type', 'delivered')['raw'])->toContain('"status": "delivered"');

    $json = json_encode($details);

    foreach (['correlation_id', 'recipient_hash', 'backfill_key', 'body_parameters', 'job_id', (string) $row->correlation_id] as $forbidden) {
        expect($json)->not->toContain($forbidden);
    }
});

it('shows "Read: not reported" for a delivered reminder with no read, never "unread"', function (): void {
    pageAdmin();
    $row = pageReminder(['accepted_at' => now()->subHour(), 'delivered_at' => now()->subMinutes(59)]);

    $details = Livewire::test(WhatsAppReminders::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];
    $step = collect($details['timeline'])->firstWhere('type', 'read_not_reported');

    expect($step['label'])->toBe('Read: not reported')
        ->and($step['hint'])->toContain('read receipts on')
        ->and(json_encode($details))->not->toContain('Unread');
});

it('renders an older record without text and says why', function (): void {
    pageAdmin();
    $row = pageReminder(['source' => 'backfill', 'backfill_key' => 'audit:9', 'accepted_at' => now()->subDay(), 'recipient_phone' => null, 'recipient_masked' => null]);

    Livewire::test(WhatsAppReminders::class)
        ->assertSee('Older record')
        ->assertSee('Message text was not stored for reminders sent before detailed logging');

    $details = Livewire::test(WhatsAppReminders::class)->call('loadDetails', EncryptedId::encode($row->id))->effects['returns'][0];

    expect($details['message']['stored'])->toBeFalse()
        ->and($details['is_backfill'])->toBeTrue()
        ->and($details['phone'])->toBeNull()
        ->and(collect($details['timeline'])->pluck('label')->all())->toContain('Accepted by Meta');
});

it('returns nothing for a tampered or unknown id', function (): void {
    pageAdmin();

    $component = Livewire::test(WhatsAppReminders::class);

    expect($component->call('loadDetails', 'not-an-id')->effects['returns'][0])->toBeNull()
        ->and($component->call('loadDetails', EncryptedId::encode(999_999))->effects['returns'][0])->toBeNull();
});

it('marks rejected and failed rows and shows the plain reason', function (): void {
    pageAdmin();
    pageReminder(['rejected_at' => now(), 'error_code' => '132001']);

    Livewire::test(WhatsAppReminders::class)
        ->assertSeeHtml('whatsapp-reminders-page__row--problem')
        ->assertSee('Rejected by Meta')
        ->assertSee('Template not found');
});

it('keeps the detail modal mounted and opened by Alpine only, with no inline styles', function (): void {
    pageAdmin();

    $html = Livewire::test(WhatsAppReminders::class)->html();

    expect(substr_count($html, 'x-trap.noscroll="detailOpen"'))->toBe(1);

    foreach (['whatsapp-reminders.blade.php', 'partials/whatsapp-reminder-details-modal.blade.php'] as $view) {
        expect(file_get_contents(resource_path('views/filament/admin/pages/'.$view)))->not->toContain('style=')
            ->not->toMatch('/\\b(sm|md|lg|xl):[a-z]/');
    }
});

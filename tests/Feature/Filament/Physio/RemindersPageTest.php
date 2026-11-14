<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\TherapistReminderRowData;
use App\Domains\Appointments\DTO\TherapistReminderStepData;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Notifications;
use App\Filament\Physio\Pages\Reminders;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'app.timezone' => 'Asia/Beirut',
        'whatsapp_reminder_log.therapist_default_per_page' => 20,
    ]);
    // Thursday 12 November 2026, 10:00 in Beirut.
    Carbon::setTestNow(Carbon::create(2026, 11, 12, 10, 0, 0, 'Asia/Beirut'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $profile
 */
function remindersPageTherapist(string $plan = 'basic', string $zone = 'Asia/Beirut', array $profile = []): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => $zone, ...$profile]);

    $features = match ($plan) {
        'starter' => SubscriptionPlanFeatureCatalog::starterFeatures(),
        'trial' => SubscriptionPlanFeatureCatalog::freeTrialFeatures(),
        default => SubscriptionPlanFeatureCatalog::basicFeatures(),
    };
    $planRow = SubscriptionPlan::factory()->create(['features' => $features, 'is_free_trial' => $plan === 'trial']);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $planRow->id]);

    return $user->fresh(['therapistProfile']);
}

function remindersPageMobile(): string
{
    return '+96170'.fake()->unique()->numerify('######');
}

/**
 * @param  array<string, mixed>  $patient
 */
function remindersPagePatient(User $therapist, string $first = 'Rana', string $last = 'Saleh', ?string $phone = 'mobile', array $patient = []): Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => $first,
        'middle_name' => null,
        'last_name' => $last,
        'phone' => $phone === 'mobile' ? remindersPageMobile() : $phone,
    ]);

    return Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id, ...$patient])->load('user');
}

function remindersPageGuardian(Patient $patient, string $first = 'Hala', string $last = 'Saleh', ?string $phone = 'mobile'): User
{
    $guardian = User::factory()->patient()->create([
        'first_name' => $first,
        'middle_name' => null,
        'last_name' => $last,
        'phone' => $phone === 'mobile' ? remindersPageMobile() : $phone,
    ]);
    GuardianPatient::query()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $patient->id, 'relationship' => 'mother']);

    return $guardian;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function remindersPageAppointment(User $therapist, ?Patient $patient, array $attributes = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient?->id,
        'guest_patient_name' => $patient === null ? 'Walk In Guest' : null,
        'date' => '2026-11-12',
        'time' => '15:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'status' => 'scheduled',
        'location_type' => 'clinic',
        'therapist_location_id' => null,
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
        ...$attributes,
    ]);
}

/**
 * A reminder log row as the send path leaves it: delivered an hour ago unless overridden.
 *
 * @param  array<string, mixed>  $overrides
 */
function remindersPageMessage(User $therapist, ?Patient $patient = null, array $overrides = []): AppointmentReminderMessage
{
    $at = now()->subHour();

    return AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'therapist_id' => $therapist->id,
        'patient_id' => $patient?->id,
        'patient_name' => $patient?->user?->fullName() ?? 'Rana Saleh',
        'recipient_user_id' => $patient?->user_id,
        'recipient_kind' => 'patient',
        'recipient_name' => $patient?->user?->fullName(),
        'appointment_date' => '2026-11-13',
        'appointment_time' => '14:30:00',
        'appointment_timezone' => 'Asia/Beirut',
        'location_type' => 'clinic',
        'location_label' => 'Hamra Clinic',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => $at,
        'queued_at' => $at,
        'accepted_at' => $at,
        'sent_at' => $at,
        'delivered_at' => $at,
        ...$overrides,
    ]);
}

/** A purchasable Basic plan in the catalogue, so the lock screen can name it. */
function remindersPageBasicCatalogPlan(): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create([
        'name' => SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME,
        'price' => 30,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
}

function remindersPage(User $therapist, array $query = []): Testable
{
    test()->actingAs($therapist);

    // Always set the query string: Livewire keeps the last one for later tests in the same case.
    return Livewire::withQueryParams($query)->test(Reminders::class);
}

/** Opens on Upcoming explicitly: the page itself now defaults to Past. */
function remindersUpcoming(User $therapist, array $query = []): Testable
{
    return remindersPage($therapist, ['tab' => 'upcoming', ...$query]);
}

function remindersPast(User $therapist, array $query = []): Testable
{
    return remindersPage($therapist, ['tab' => 'past', ...$query]);
}

/**
 * The page's own markup: from the .rm-page root to Filament's action-modal host that follows it
 * (Filament's, not ours, and it carries its own inline style), without Livewire's snapshot.
 */
function remindersPageMarkup(Testable $component): string
{
    $html = $component->html();
    $start = strpos($html, 'class="rm-page');
    $end = strpos($html, 'wire:partial="action-modals"');
    $html = substr($html, $start !== false ? $start : 0, $end !== false && $start !== false ? $end - $start : null);

    return preg_replace('/wire:(snapshot|effects)="[^"]*"/', '', $html) ?? $html;
}

/**
 * @return list<string> the SQL of every query that touches reminder, appointment or patient tables
 */
function remindersPageDataQueries(callable $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run();
    $queries = array_map(static fn (array $query): string => (string) $query['query'], DB::getQueryLog());
    DB::disableQueryLog();

    return array_values(array_filter($queries, static fn (string $sql): bool => preg_match(
        '/"(appointment_schedules|appointment_reminder_messages|appointment_reminder_message_events|patients|guardian_patients)"/',
        $sql,
    ) === 1));
}

/**
 * @return list<TherapistReminderRowData>
 */
function remindersRows(Testable $component): array
{
    return $component->viewData('rows')->getCollection()->all();
}

/**
 * @return array<string, TherapistReminderRowData> patient name => row
 */
function remindersRowsByName(Testable $component): array
{
    $rows = [];

    foreach (remindersRows($component) as $row) {
        $rows[$row->patientName] = $row;
    }

    return $rows;
}

/**
 * @return list<array{0: string, 1: bool, 2: string|null, 3: bool}> key, reached, time, problem per step
 */
function remindersSteps(TherapistReminderRowData $row): array
{
    return array_map(static fn (TherapistReminderStepData $step): array => [$step->key, $step->reached, $step->time, $step->problem], $row->steps);
}

describe('access and navigation', function (): void {
    it('sits first in Account, above Notifications and Settings', function (): void {
        expect(Reminders::getNavigationGroup())->toBe('Account')
            ->and(Reminders::getNavigationLabel())->toBe('WhatsApp reminders')
            ->and(Reminders::getNavigationSort())->toBe(900)
            ->and(Reminders::getNavigationSort())->toBeLessThan(Notifications::getNavigationSort())
            ->and(Reminders::getNavigationSort())->toBeLessThan(Settings::getNavigationSort())
            ->and(Reminders::getSlug())->toBe('reminders')
            // A chat icon, so it no longer looks like the Notifications bell.
            ->and(Reminders::getNavigationIcon())->toBe('heroicon-o-chat-bubble-left-right')
            ->and(Reminders::getNavigationIcon())->not->toBe(Notifications::getNavigationIcon());
    });

    it('opens for Basic and Free Trial, on the Past tab by default', function (string $plan): void {
        $therapist = remindersPageTherapist($plan);
        $this->actingAs($therapist);

        $this->get(Reminders::getUrl(panel: 'physio'))
            ->assertOk()
            ->assertSee('WhatsApp reminders')
            ->assertSee('Upcoming')
            ->assertSee('Past');

        expect(Reminders::shouldRegisterNavigation())->toBeTrue();

        remindersPage($therapist)
            ->assertSet('tab', 'past')
            ->assertSeeHtml('data-view="past"')
            ->assertDontSeeHtml('data-view="upcoming"')
            // Past is the first tab button, Upcoming the second; Past is the default.
            ->assertSeeInOrder(['>Past</button>', '>Upcoming</button>'], false);
    })->with(['basic', 'trial']);
});

describe('tabs', function (): void {
    it('splits Upcoming and Past by the appointment start, with no appointment time in both', function (): void {
        $therapist = remindersPageTherapist();
        // Armed, later today.
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Ali', 'Armed'), ['time' => '15:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        // Started this morning, reminder delivered.
        $started = remindersPageAppointment($therapist, $bea = remindersPagePatient($therapist, 'Bea', 'Started'), ['time' => '09:00:00', 'reminder_sent_at' => now()->subDay()]);
        remindersPageMessage($therapist, $bea, ['appointment_schedule_id' => $started->id, 'appointment_date' => '2026-11-12', 'appointment_time' => '09:00:00']);
        // Tomorrow, reminder delivered.
        $future = remindersPageAppointment($therapist, $cem = remindersPagePatient($therapist, 'Cem', 'Future'), ['date' => '2026-11-13', 'time' => '11:00:00', 'reminder_sent_at' => now()->subHour()]);
        remindersPageMessage($therapist, $cem, ['appointment_schedule_id' => $future->id, 'appointment_date' => '2026-11-13', 'appointment_time' => '11:00:00']);
        // Rescheduled to the 14th and armed again: the reminder sent for the 11th is Past, the
        // one written for the 13th (still ahead) is in neither tab.
        $moved = remindersPageAppointment($therapist, $dia = remindersPagePatient($therapist, 'Dia', 'Moved'), ['date' => '2026-11-14', 'time' => '11:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        remindersPageMessage($therapist, $dia, ['appointment_schedule_id' => $moved->id, 'appointment_date' => '2026-11-11', 'appointment_time' => '11:00:00', 'occurred_at' => now()->subDays(2)]);
        remindersPageMessage($therapist, $dia, ['appointment_schedule_id' => $moved->id, 'appointment_date' => '2026-11-13', 'appointment_time' => '09:00:00', 'occurred_at' => now()->subHours(3)]);

        $upcoming = remindersRows(remindersUpcoming($therapist));
        $past = remindersRows(remindersPast($therapist));
        $labels = static fn (array $rows): array => array_map(static fn (TherapistReminderRowData $row): string => $row->appointmentLabel, $rows);

        expect(array_map(static fn (TherapistReminderRowData $row): string => $row->patientName, $upcoming))->toBe(['Ali Armed', 'Cem Future', 'Dia Moved'])
            ->and(array_map(static fn (TherapistReminderRowData $row): string => $row->patientName, $past))->toBe(['Bea Started', 'Dia Moved'])
            ->and($labels($upcoming))->toBe(['Thu, Nov 12, 2026 at 3:00 PM', 'Fri, Nov 13, 2026 at 11:00 AM', 'Sat, Nov 14, 2026 at 11:00 AM'])
            ->and($labels($past))->toBe(['Thu, Nov 12, 2026 at 9:00 AM', 'Wed, Nov 11, 2026 at 11:00 AM'])
            ->and(array_intersect($labels($upcoming), $labels($past)))->toBe([])
            ->and($upcoming[2]->label)->toBe(TherapistReminderLabel::Scheduled)
            ->and($upcoming[1]->label)->toBe(TherapistReminderLabel::Delivered);
    });

    it('takes now from the practice zone', function (): void {
        // 10:00 in Beirut is 03:00 in New York: 05:00 on the 12th has passed in one and not the other.
        $beirut = remindersPageTherapist();
        $newYork = remindersPageTherapist(zone: 'America/New_York');

        foreach ([[$beirut, 'Asia/Beirut'], [$newYork, 'America/New_York']] as [$therapist, $zone]) {
            $appointment = remindersPageAppointment($therapist, $patient = remindersPagePatient($therapist, 'Zoe', 'Early'), ['time' => '05:00:00', 'timezone' => $zone, 'reminder_sent_at' => now()->subDay()]);
            remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-11-12', 'appointment_time' => '05:00:00', 'appointment_timezone' => $zone]);
        }

        expect(count(remindersRows(remindersUpcoming($beirut))))->toBe(0)
            ->and(count(remindersRows(remindersPast($beirut))))->toBe(1)
            ->and(count(remindersRows(remindersUpcoming($newYork))))->toBe(1)
            ->and(count(remindersRows(remindersPast($newYork))))->toBe(0);
    });

    it('lists only appointments that have a reminder', function (): void {
        $therapist = remindersPageTherapist();
        $job = static fn (): string => (string) Str::uuid();
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'No', 'Job'), ['time' => '11:00:00']);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Opted', 'Out', patient: ['appointment_reminders_enabled' => false, 'appointment_reminders_disabled_by' => 'patient']), ['time' => '11:30:00', 'reminder_job_id' => $job()]);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'No', 'Phone', phone: null), ['time' => '12:00:00', 'reminder_job_id' => $job()]);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Gone', 'Cancelled'), ['time' => '12:30:00', 'status' => 'cancelled', 'reminder_job_id' => $job()]);
        remindersPageAppointment($therapist, null, ['time' => '13:00:00', 'reminder_job_id' => $job()]);
        $notSent = remindersPageAppointment($therapist, $notSentPatient = remindersPagePatient($therapist, 'Not', 'Reached'), ['time' => '13:30:00']);
        remindersPageMessage($therapist, $notSentPatient, ['appointment_schedule_id' => $notSent->id, 'appointment_date' => '2026-11-12', 'appointment_time' => '13:30:00', 'status' => ReminderMessageStatus::NotSent, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'closed_at' => now(), 'closed_reason' => 'no_contact']);
        $rejected = remindersPageAppointment($therapist, $rejectedPatient = remindersPagePatient($therapist, 'Meta', 'Refused'), ['time' => '14:00:00']);
        remindersPageMessage($therapist, $rejectedPatient, ['appointment_schedule_id' => $rejected->id, 'appointment_date' => '2026-11-12', 'appointment_time' => '14:00:00', 'status' => ReminderMessageStatus::Rejected, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'rejected_at' => now()]);
        // No phone of their own, but an active guardian with one: the reminder goes to the guardian.
        remindersPageGuardian($guarded = remindersPagePatient($therapist, 'Guard', 'Ok', phone: null));
        remindersPageAppointment($therapist, $guarded, ['time' => '14:30:00', 'reminder_job_id' => $job()]);
        // Past: no-reminder rows and an appointment that never had a reminder.
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Past', 'NotSent'), ['appointment_date' => '2026-11-11', 'status' => ReminderMessageStatus::NotSent, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'closed_at' => now(), 'closed_reason' => 'opted_out']);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Past', 'Rejected'), ['appointment_date' => '2026-11-10', 'status' => ReminderMessageStatus::Rejected, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'rejected_at' => now()]);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Past', 'Plain'), ['time' => '08:00:00', 'status' => 'completed']);

        expect(array_keys(remindersRowsByName(remindersUpcoming($therapist))))->toBe(['Guard Ok'])
            ->and(remindersRows(remindersPast($therapist)))->toBe([]);

        remindersUpcoming($therapist)->assertSee('Guard Ok')->assertDontSee('Walk In Guest')->assertDontSee('Opted Out');
    });
});

describe('labels and tracker', function (): void {
    /**
     * One upcoming appointment tomorrow per reminder state, with its current row.
     */
    function remindersEveryState(User $therapist): void
    {
        $states = [
            'Queued Row' => ['status' => ReminderMessageStatus::Queued, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null],
            'Sent Recent' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null],
            'Sent Stuck' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => now()->subHours(5), 'accepted_at' => now()->subHours(5), 'sent_at' => now()->subHours(5)],
            'Got Delivered' => [],
            'Was Read' => ['status' => ReminderMessageStatus::Read, 'read_at' => now()],
            'Has Failed' => ['status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now(), 'error_code' => '131026'],
        ];
        $hour = 9;

        foreach ($states as $name => $overrides) {
            [$first, $last] = explode(' ', $name);
            $time = sprintf('%02d:00:00', $hour++);
            $sent = ($overrides['status'] ?? null) !== ReminderMessageStatus::Queued;
            $appointment = remindersPageAppointment($therapist, $patient = remindersPagePatient($therapist, $first, $last), [
                'date' => '2026-11-13',
                'time' => $time,
                'reminder_job_id' => $sent ? null : (string) Str::uuid(),
                'reminder_sent_at' => $sent ? now()->subHour() : null,
            ]);
            remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-11-13', 'appointment_time' => $time, ...$overrides]);
        }
    }

    /**
     * One past reminder (appointment yesterday) per state a Past row can be in.
     */
    function remindersEveryPastState(User $therapist): void
    {
        $states = [
            'Sent Recent' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null],
            'Sent Stuck' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => now()->subHours(5), 'accepted_at' => now()->subHours(5), 'sent_at' => now()->subHours(5)],
            'Got Delivered' => [],
            'Was Read' => ['status' => ReminderMessageStatus::Read, 'read_at' => now()],
            'Has Failed' => ['status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now(), 'error_code' => '131026'],
        ];
        $hour = 9;

        foreach ($states as $name => $overrides) {
            [$first, $last] = explode(' ', $name);
            remindersPageMessage($therapist, remindersPagePatient($therapist, $first, $last), ['appointment_date' => '2026-11-11', 'appointment_time' => sprintf('%02d:00:00', $hour++), ...$overrides]);
        }
    }

    it('shows six labels only, with failed as Not delivered and stuck as No confirmation yet', function (): void {
        $therapist = remindersPageTherapist();
        remindersEveryState($therapist);

        $component = remindersUpcoming($therapist);
        $rows = remindersRowsByName($component);
        $markup = remindersPageMarkup($component);

        expect(array_map(static fn (TherapistReminderRowData $row): string => $row->label->label(), $rows))->toBe([
            'Queued Row' => 'Scheduled',
            'Sent Recent' => 'Sent',
            'Sent Stuck' => 'No confirmation yet',
            'Got Delivered' => 'Delivered',
            'Was Read' => 'Read',
            'Has Failed' => 'Not delivered',
        ])
            ->and(TherapistReminderLabel::cases())->toHaveCount(6)
            ->and(substr_count($markup, 'data-label-key="not_delivered"'))->toBe(1)
            ->and(substr_count($markup, 'data-label-key="no_confirmation"'))->toBe(1)
            ->and($markup)->toMatch('/class="rm-chip rm-chip--red" data-label-key="not_delivered"/')
            ->and($markup)->toMatch('/class="rm-chip rm-chip--amber" data-label-key="no_confirmation"/')
            ->and(substr_count($markup, 'Check the patient&#039;s number or call them.'))->toBe(1)
            ->and(substr_count($markup, 'Sent, but the patient&#039;s phone hasn&#039;t confirmed it yet. They may be offline. Consider calling them before the appointment.'))->toBe(1)
            ->and($markup)->not->toContain('The patient did not receive this reminder.')
            ->and($markup)->not->toContain('never confirmed it')
            ->and($markup)->toContain('data-label-key="scheduled"')
            ->and($markup)->toContain('data-label-key="sent"')
            ->and($markup)->toContain('data-label-key="delivered"')
            ->and($markup)->toContain('data-label-key="read"');

        foreach (['Not sent', 'Needs attention', 'No reminder', 'Expected around', 'Sending shortly'] as $gone) {
            expect($markup)->not->toContain($gone);
        }
    });

    it('fills the tracker steps and times for each state, in the practice zone', function (): void {
        $therapist = remindersPageTherapist();
        remindersEveryState($therapist);

        $component = remindersUpcoming($therapist);
        $rows = remindersRowsByName($component);
        $markup = remindersPageMarkup($component);

        // The rows were sent an hour ago (09:00 Beirut), read now (10:00).
        expect(remindersSteps($rows['Queued Row']))->toBe([['scheduled', true, null, false], ['sent', false, null, false], ['delivered', false, null, false], ['read', false, null, false]])
            ->and(remindersSteps($rows['Sent Recent']))->toBe([['scheduled', true, null, false], ['sent', true, 'Nov 12, 9:00 AM', false], ['delivered', false, null, false], ['read', false, null, false]])
            ->and(remindersSteps($rows['Got Delivered']))->toBe([['scheduled', true, null, false], ['sent', true, 'Nov 12, 9:00 AM', false], ['delivered', true, 'Nov 12, 9:00 AM', false], ['read', false, null, false]])
            ->and(remindersSteps($rows['Was Read']))->toBe([['scheduled', true, null, false], ['sent', true, 'Nov 12, 9:00 AM', false], ['delivered', true, 'Nov 12, 9:00 AM', false], ['read', true, 'Nov 12, 10:00 AM', false]])
            ->and(remindersSteps($rows['Has Failed']))->toBe([['scheduled', true, null, false], ['sent', true, 'Nov 12, 9:00 AM', false], ['delivered', false, null, true], ['read', false, null, false]])
            ->and(remindersSteps($rows['Sent Stuck'])[1])->toBe(['sent', true, 'Nov 12, 5:00 AM', false])
            ->and($rows['Has Failed']->steps[2]->label)->toBe('Not delivered')
            // Upcoming rows are chip and "when" only: no tracker, bar or disclosure.
            ->and($markup)->not->toContain('rm-tracker')
            ->and($markup)->not->toContain('rm-bar')
            ->and($markup)->not->toContain('rm-toggle')
            ->and(substr_count($markup, 'WhatsApp only reports reads when the patient has read receipts on. Delivered can be the final step.'))->toBe(1);
    });

    it('renders the tracker of each Past row in its expandable detail', function (): void {
        $therapist = remindersPageTherapist();
        remindersEveryPastState($therapist);

        $markup = remindersPageMarkup(remindersPast($therapist));

        expect(substr_count($markup, 'data-step="read"'))->toBe(5)
            ->and(preg_match_all('/data-step="scheduled"\s+data-reached="true"/', $markup))->toBe(5)
            ->and(preg_match_all('/data-step="read"\s+data-reached="true"/', $markup))->toBe(1)
            ->and(preg_match_all('/data-step="delivered"\s+data-reached="false"/', $markup))->toBe(3)
            ->and(substr_count($markup, 'class="rm-bar"'))->toBe(5)
            ->and(substr_count($markup, 'class="rm-tracker"'))->toBe(5)
            ->and(substr_count($markup, 'WhatsApp only reports reads when the patient has read receipts on. Delivered can be the final step.'))->toBe(1);
    });

    it('draws the progress bar with the failed step red and the unconfirmed step amber', function (): void {
        $therapist = remindersPageTherapist();
        remindersEveryPastState($therapist);

        $component = remindersPast($therapist);
        $rows = remindersRowsByName($component);
        $markup = remindersPageMarkup($component);

        // Newest appointment first.
        expect(array_map(static fn (TherapistReminderRowData $row): int => $row->progress, $rows))->toBe([
            'Has Failed' => 2,
            'Was Read' => 4,
            'Got Delivered' => 3,
            'Sent Stuck' => 2,
            'Sent Recent' => 2,
        ])
            ->and($rows['Got Delivered']->latestEventLabel)->toBe('Delivered · Nov 12, 9:00 AM')
            ->and($rows['Has Failed']->latestEventLabel)->toBe('Sent · Nov 12, 9:00 AM')
            ->and($markup)->toContain('aria-label="Step 4 of 4: Read"')
            ->and($markup)->toContain('aria-label="Step 2 of 4: Not delivered"')
            ->and($markup)->toContain('aria-label="Step 2 of 4: No confirmation yet"')
            // One flagged segment each, at the same position (the third, delivery).
            ->and(substr_count($markup, 'data-seg="problem"'))->toBe(1)
            ->and(substr_count($markup, 'data-seg="waiting"'))->toBe(1)
            // Livewire puts its block comments between the segments.
            ->and($markup)->toMatch('/aria-label="Step 2 of 4: Not delivered">(?:\s|<!--.*?-->)*(?:<span class="rm-bar__seg" data-seg="reached"><\/span>(?:\s|<!--.*?-->)*){2}<span class="rm-bar__seg" data-seg="problem"><\/span>/')
            ->and($markup)->toMatch('/aria-label="Step 2 of 4: No confirmation yet">(?:\s|<!--.*?-->)*(?:<span class="rm-bar__seg" data-seg="reached"><\/span>(?:\s|<!--.*?-->)*){2}<span class="rm-bar__seg" data-seg="waiting"><\/span>/')
            ->and(substr_count($markup, 'rm-step--problem'))->toBe(1)
            ->and(substr_count($markup, 'rm-step--waiting'))->toBe(1)
            ->and(substr_count($markup, 'data-seg="reached"'))->toBe(2 + 2 + 3 + 4 + 2);
    });

    it('takes the sent time from accepted_at when that is all there is, in a non-Beirut zone', function (): void {
        $therapist = remindersPageTherapist(zone: 'America/New_York');
        remindersPageMessage($therapist, remindersPagePatient($therapist), ['appointment_date' => '2026-11-11', 'sent_at' => null, 'accepted_at' => Carbon::create(2026, 11, 11, 18, 0, 0, 'Asia/Beirut'), 'delivered_at' => Carbon::create(2026, 11, 11, 18, 5, 0, 'Asia/Beirut')]);

        $row = remindersRows(remindersPast($therapist))[0];

        expect(remindersSteps($row))->toBe([['scheduled', true, null, false], ['sent', true, 'Nov 11, 11:00 AM', false], ['delivered', true, 'Nov 11, 11:05 AM', false], ['read', false, null, false]]);
    });
});

describe('not delivered and no confirmation timing and copy', function (): void {
    it('uses a three hour delivery wait from the config', function (): void {
        expect(config('whatsapp_reminder_log.therapist_not_delivered_after_hours'))->toBe(3);
    });

    it('shows a failed reminder as Not delivered at once, and a sent one as No confirmation yet only after the wait', function (): void {
        $hours = (int) config('whatsapp_reminder_log.therapist_not_delivered_after_hours');
        $therapist = remindersPageTherapist();
        $rows = [
            // Failed one minute after it was sent.
            'Fast Failed' => ['status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'occurred_at' => now()->subMinutes(2), 'accepted_at' => now()->subMinutes(2), 'sent_at' => now()->subMinutes(2), 'failed_at' => now()->subMinute()],
            'Just Under' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => now()->subHours($hours)->addMinute(), 'accepted_at' => now()->subHours($hours)->addMinute(), 'sent_at' => now()->subHours($hours)->addMinute()],
            'Just Over' => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => now()->subHours($hours)->subMinute(), 'accepted_at' => now()->subHours($hours)->subMinute(), 'sent_at' => now()->subHours($hours)->subMinute()],
        ];
        $time = 9;

        foreach ($rows as $name => $overrides) {
            [$first, $last] = explode(' ', $name);
            $at = sprintf('%02d:00:00', $time++);
            // One upcoming appointment and one past reminder per case.
            $appointment = remindersPageAppointment($therapist, $patient = remindersPagePatient($therapist, $first, $last), ['date' => '2026-11-13', 'time' => $at, 'reminder_sent_at' => now()->subMinutes(2)]);
            remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-11-13', 'appointment_time' => $at, ...$overrides]);
            remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11', 'appointment_time' => $at, ...$overrides]);
        }

        // The tracker (and its flagged step) is on Past only; Upcoming shows the chip and hint.
        foreach ([[remindersUpcoming($therapist), 0], [remindersPast($therapist), 1]] as [$component, $flaggedSteps]) {
            $byName = remindersRowsByName($component);
            $markup = remindersPageMarkup($component);

            expect($byName['Fast Failed']->label)->toBe(TherapistReminderLabel::NotDelivered)
                ->and($byName['Fast Failed']->steps[2]->problem)->toBeTrue()
                ->and($byName['Just Under']->label)->toBe(TherapistReminderLabel::Sent)
                ->and($byName['Just Under']->hint)->toBeNull()
                ->and(array_filter($byName['Just Under']->steps, static fn (TherapistReminderStepData $step): bool => $step->problem || $step->waiting))->toBe([])
                ->and($byName['Just Over']->label)->toBe(TherapistReminderLabel::NoConfirmation)
                ->and($byName['Just Over']->steps[2]->problem)->toBeFalse()
                ->and($byName['Just Over']->steps[2]->waiting)->toBeTrue()
                ->and(substr_count($markup, 'data-label-key="not_delivered"'))->toBe(1)
                ->and(substr_count($markup, 'data-label-key="no_confirmation"'))->toBe(1)
                ->and(substr_count($markup, 'rm-step--problem'))->toBe($flaggedSteps)
                ->and(substr_count($markup, 'rm-step--waiting'))->toBe($flaggedSteps)
                ->and(substr_count($markup, 'class="rm-hint"'))->toBe(2)
                ->and(substr_count($markup, 'class="rm-alert rm-alert--red"'))->toBe(1)
                ->and(substr_count($markup, 'class="rm-alert rm-alert--amber"'))->toBe(1);
        }
    });

    it('words Not delivered for the tab', function (): void {
        $therapist = remindersPageTherapist();
        $failed = ['status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()];
        $appointment = remindersPageAppointment($therapist, $patient = remindersPagePatient($therapist), ['date' => '2026-11-13', 'time' => '14:30:00', 'reminder_sent_at' => now()->subHour()]);
        remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, ...$failed]);
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11', ...$failed]);

        $upcoming = remindersUpcoming($therapist);
        $past = remindersPast($therapist);

        expect(remindersRows($upcoming)[0]->hint)->toBe("Check the patient's number or call them.")
            ->and(remindersRows($past)[0]->hint)->toBe('The patient did not receive this reminder.');

        $upcoming->assertSee("Check the patient's number or call them.")->assertDontSee('The patient did not receive this reminder.');
        $past->assertSee('The patient did not receive this reminder.')->assertDontSee("Check the patient's number or call them.");
    });

    it('words No confirmation yet for the tab, with the patient link, and never as a failure', function (): void {
        $therapist = remindersPageTherapist();
        $stuck = now()->subHours(5);
        $unconfirmed = ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => $stuck, 'accepted_at' => $stuck, 'sent_at' => $stuck];
        $appointment = remindersPageAppointment($therapist, $patient = remindersPagePatient($therapist), ['date' => '2026-11-13', 'time' => '14:30:00', 'reminder_sent_at' => $stuck]);
        remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, ...$unconfirmed]);
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11', ...$unconfirmed]);

        $upcoming = remindersUpcoming($therapist);
        $past = remindersPast($therapist);
        $upcomingHint = "Sent, but the patient's phone hasn't confirmed it yet. They may be offline. Consider calling them before the appointment.";
        $pastHint = "Sent, but the patient's phone never confirmed it. They may have been offline.";

        expect(remindersRows($upcoming)[0]->label)->toBe(TherapistReminderLabel::NoConfirmation)
            ->and(remindersRows($upcoming)[0]->hint)->toBe($upcomingHint)
            ->and(remindersRows($past)[0]->label)->toBe(TherapistReminderLabel::NoConfirmation)
            ->and(remindersRows($past)[0]->hint)->toBe($pastHint);

        foreach ([[$upcoming, $upcomingHint], [$past, $pastHint]] as [$component, $hint]) {
            $component->assertSee('No confirmation yet')
                ->assertDontSee('The patient did not receive this reminder.')
                ->assertDontSee("Check the patient's number or call them.");
            expect(remindersPageMarkup($component))->toMatch('/<p class="rm-hint">'.preg_quote(e($hint), '/').'<\/p>(?:\s|<!--.*?-->)*<a class="rm-action" href="[^"]+" wire:navigate>Open patient<\/a>/');
        }
    });

    it('flips a late delivered or read report to Delivered or Read, and lets failed win', function (): void {
        $therapist = remindersPageTherapist();
        $stuck = now()->subHours(5);
        $message = remindersPageMessage($therapist, remindersPagePatient($therapist), ['appointment_date' => '2026-11-11', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => $stuck, 'accepted_at' => $stuck, 'sent_at' => $stuck]);

        expect(remindersRows(remindersPast($therapist))[0]->label)->toBe(TherapistReminderLabel::NoConfirmation);

        $message->update(['status' => ReminderMessageStatus::Delivered, 'delivered_at' => now()]);
        $delivered = remindersPast($therapist);
        expect(remindersRows($delivered)[0]->label)->toBe(TherapistReminderLabel::Delivered)
            ->and(remindersRows($delivered)[0]->hint)->toBeNull()
            ->and(collect($delivered->viewData('filters'))->pluck('count', 'value')->only(['not_delivered', 'no_confirmation', 'delivered'])->all())
            ->toBe(['not_delivered' => 0, 'no_confirmation' => 0, 'delivered' => 1]);

        $message->update(['status' => ReminderMessageStatus::Read, 'read_at' => now()]);
        expect(remindersRows(remindersPast($therapist))[0]->label)->toBe(TherapistReminderLabel::Read);

        $message->update(['status' => ReminderMessageStatus::Failed, 'failed_at' => now()]);
        expect(remindersRows(remindersPast($therapist))[0]->label)->toBe(TherapistReminderLabel::NotDelivered);
    });
});

describe('search and pages', function (): void {
    it('pages both tabs in the database', function (): void {
        config(['whatsapp_reminder_log.therapist_default_per_page' => 2]);
        $therapist = remindersPageTherapist();

        foreach (['Ann', 'Ben', 'Cat', 'Dan', 'Eve'] as $index => $first) {
            remindersPageAppointment($therapist, remindersPagePatient($therapist, $first, 'Ahead'), ['date' => '2026-11-13', 'time' => sprintf('%02d:00:00', 9 + $index), 'reminder_job_id' => (string) Str::uuid()]);
            remindersPageMessage($therapist, remindersPagePatient($therapist, $first, 'Before'), ['appointment_date' => sprintf('2026-11-%02d', 10 - $index)]);
        }

        $upcoming = remindersUpcoming($therapist);

        expect($upcoming->viewData('rows')->total())->toBe(5)
            ->and(array_keys(remindersRowsByName($upcoming)))->toBe(['Ann Ahead', 'Ben Ahead']);

        $upcoming->assertSee('Showing 1 to 2 of 5 reminders')
            ->call('goToPage', 2)
            ->assertSet('listPage', 2);

        expect(array_keys(remindersRowsByName($upcoming)))->toBe(['Cat Ahead', 'Dan Ahead']);

        // A page past the last one goes back to the first.
        $upcoming->call('goToPage', 9)->assertSet('listPage', 1);
        expect(array_keys(remindersRowsByName($upcoming)))->toBe(['Ann Ahead', 'Ben Ahead']);

        $past = remindersPast($therapist)->call('goToPage', 3);

        expect($past->viewData('rows')->total())->toBe(5)
            ->and(array_keys(remindersRowsByName($past)))->toBe(['Eve Before']);

        // A new search, or another tab, starts on the first page.
        $past->call('goToPage', 2)->set('search', 'Before')->assertSet('listPage', 1);
        $past->call('goToPage', 2)->call('setTab', 'upcoming')->assertSet('listPage', 1);

        // A new status starts on the first page too; another tab drops the status.
        $past = remindersPast($therapist)->call('goToPage', 2)->call('setStatus', 'delivered')->assertSet('status', 'delivered')->assertSet('listPage', 1);
        $past->call('goToPage', 2)->set('status', 'not_delivered')->assertSet('listPage', 1);
        $past->call('setStatus', 'delivered')->call('setTab', 'upcoming')->assertSet('status', '')->assertSet('tab', 'upcoming');

        // A new date range starts on the first page too, by button or by URL property.
        remindersPast($therapist)->call('goToPage', 2)->call('setRange', '30')->assertSet('range', '30')->assertSet('listPage', 1)
            ->call('goToPage', 2)->set('range', 'all')->assertSet('listPage', 1);
    });

    it('searches the live name in Upcoming and the snapshot name in Past, with wildcards taken literally', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Ali_Nasser', 'Armed'), ['time' => '15:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'AliXNasser', 'Armed'), ['time' => '16:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Lina', 'Old'), ['appointment_date' => '2026-11-11', 'patient_name' => '100% Lina']);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Lina', 'Plain'), ['appointment_date' => '2026-11-10', 'patient_name' => '100 Lina']);

        expect(array_keys(remindersRowsByName(remindersUpcoming($therapist, ['q' => 'ali_']))))->toBe(['Ali_Nasser Armed'])
            ->and(array_keys(remindersRowsByName(remindersUpcoming($therapist, ['q' => 'xnasser armed']))))->toBe(['AliXNasser Armed'])
            ->and(array_keys(remindersRowsByName(remindersPast($therapist, ['q' => '0% l']))))->toBe(['100% Lina'])
            ->and(array_keys(remindersRowsByName(remindersPast($therapist, ['q' => 'LINA']))))->toBe(['100% Lina', '100 Lina']);
    });

    it('costs the same number of queries for one appointment or fifteen', function (): void {
        $therapist = remindersPageTherapist();
        $add = static function (int $index) use ($therapist): void {
            $patient = remindersPagePatient($therapist, 'Many', 'P'.$index, phone: $index % 2 === 0 ? null : 'mobile');
            remindersPageGuardian($patient);
            $appointment = remindersPageAppointment($therapist, $patient, ['date' => '2026-11-13', 'time' => sprintf('%02d:%02d:00', 8 + intdiv($index, 4), ($index % 4) * 15), 'reminder_job_id' => (string) Str::uuid()]);
            remindersPageMessage($therapist, $patient, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-11-13', 'appointment_time' => $appointment->time, 'status' => ReminderMessageStatus::Queued, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null]);
            remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11']);
        };
        $add(0);

        $render = static fn (callable $page): int => count(remindersPageDataQueries(fn () => $page()->html()));
        $upcoming = $render(fn () => remindersUpcoming($therapist));
        $past = $render(fn () => remindersPast($therapist));

        foreach (range(1, 14) as $index) {
            $add($index);
        }

        expect(count(remindersRows(remindersUpcoming($therapist))))->toBe(15)
            ->and(count(remindersRows(remindersPast($therapist))))->toBe(15)
            ->and($render(fn () => remindersUpcoming($therapist)))->toBe($upcoming)
            ->and($render(fn () => remindersPast($therapist)))->toBe($past);
    });
});

describe('empty states and notices', function (): void {
    it('has one copy for each empty state', function (): void {
        $therapist = remindersPageTherapist();

        remindersUpcoming($therapist)
            ->assertSeeHtml('data-empty="upcoming"')
            ->assertSee('No upcoming reminders')
            ->assertSee('Reminders for your upcoming appointments will show up here.');
        remindersPast($therapist)
            ->assertSeeHtml('data-empty="past"')
            ->assertSee('No past reminders yet')
            ->assertSee('Reminders for appointments that already happened will show up here.');

        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Kept', 'Patient'), ['reminder_job_id' => (string) Str::uuid()]);

        remindersUpcoming($therapist, ['q' => 'nobody'])
            ->assertSeeHtml('data-empty="search"')
            ->assertSee('No patients match your search')
            ->assertSee('Clear search')
            ->assertDontSee('Kept Patient')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('Kept Patient')
            ->assertDontSeeHtml('data-empty=');
    });

    it('shows a paused notice when TheraLink paused reminders, also above an empty list', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Still', 'Listed'), ['appointment_date' => '2026-11-11']);

        remindersPast($therapist)->assertDontSeeHtml('data-notice="paused"');

        app(AdminSettingService::class)->getOrCreate();
        AdminSetting::query()->update(['whatsapp_reminders_enabled' => false]);

        remindersPast($therapist)
            ->assertSeeHtml('data-notice="paused"')
            ->assertSee('Reminders are paused by TheraLink')
            ->assertSee('Still Listed');
        remindersUpcoming($therapist)->assertSeeHtml('data-notice="paused"')->assertSeeHtml('data-empty="upcoming"');
    });
});

describe('URL', function (): void {
    it('opens Past from the old history link and falls back to Past for anything else', function (): void {
        $therapist = remindersPageTherapist();

        remindersPage($therapist, ['tab' => 'upcoming'])->assertSet('tab', 'upcoming');
        remindersPage($therapist, ['tab' => 'history'])
            ->assertSet('tab', 'past')
            ->assertSeeHtml('data-view="past"');
        remindersPage($therapist, ['tab' => 'bogus'])
            ->assertSet('tab', 'past')
            ->assertSeeHtml('data-view="past"');
        remindersPage($therapist)->call('setTab', 'history')->assertSet('tab', 'past');
        remindersPage($therapist)->set('tab', 'nope')->assertSet('tab', 'past');
    });

    it('restores tab, search and page from the URL', function (): void {
        config(['whatsapp_reminder_log.therapist_default_per_page' => 1]);
        $therapist = remindersPageTherapist();
        $patient = remindersPagePatient($therapist, 'Rana', 'Saleh');
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11']);
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-10']);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Karim', 'Bitar'), ['appointment_date' => '2026-11-09']);

        remindersPage($therapist, ['tab' => 'past', 'range' => '30'])->assertSet('range', '30');

        $component = remindersPage($therapist, ['tab' => 'past', 'q' => 'Rana', 'page' => 2])
            ->assertSet('tab', 'past')
            ->assertSet('search', 'Rana')
            ->assertSet('range', '7')
            ->assertSet('listPage', 2);

        expect($component->viewData('rows')->currentPage())->toBe(2)
            ->and($component->viewData('rows')->total())->toBe(2)
            ->and(remindersRows($component)[0]->appointmentLabel)->toBe('Tue, Nov 10, 2026 at 2:30 PM');

        $component->call('setTab', 'upcoming')->assertSet('listPage', 1);
    });
});

describe('therapist-safe content', function (): void {
    it('never shows message text, Meta data, template, pricing or a phone number', function (): void {
        $therapist = remindersPageTherapist();
        $patient = remindersPagePatient($therapist, 'Rana', 'Saleh', '+96170987654');
        $appointment = remindersPageAppointment($therapist, $patient, ['date' => '2026-11-13', 'time' => '14:30:00', 'reminder_sent_at' => now()->subHour()]);
        $full = remindersPageMessage($therapist, $patient, [
            'appointment_schedule_id' => $appointment->id,
            'wamid' => 'wamid.SECRETWAMID123',
            'recipient_phone' => '+96170987654',
            'recipient_masked' => '+961 70 ***654',
            'rendered_text' => 'Hello Rana, SECRET MESSAGE TEXT about your visit',
            'body_parameters' => ['Rana', 'SECRET PARAM'],
            'template' => 'appointment_reminder_clinic_secret_v9',
            'template_copy_version' => str_repeat('a', 64),
            'pricing_category' => 'utility_secret_price',
            'pricing_model' => 'PMP_SECRET',
            'billable' => true,
            'status' => ReminderMessageStatus::Delivered,
        ]);
        AppointmentReminderMessageEvent::query()->create(['message_id' => $full->id, 'type' => 'delivered', 'occurred_at' => now()->subMinutes(30), 'received_at' => now(), 'raw' => '{"secret":"RAW_EVENT_PAYLOAD"}', 'detail' => ['pricing' => 'utility_secret_price'], 'dedupe_key' => hash('sha256', 'delivered'.$full->id)]);
        $failed = remindersPageMessage($therapist, $patient, [
            'appointment_date' => '2026-11-11',
            'wamid' => 'wamid.SECRETFAILED456',
            'status' => ReminderMessageStatus::Failed,
            'failed_at' => now()->subMinutes(30),
            'delivered_at' => null,
            'error_code' => '131049',
            'error_title' => 'SECRET META TITLE',
            'error_message' => 'SECRET META MESSAGE',
            'error_details' => 'SECRET META DETAILS',
            'occurred_at' => now()->subHours(2),
        ]);
        AppointmentReminderMessageEvent::query()->create(['message_id' => $failed->id, 'type' => 'failed', 'occurred_at' => now()->subMinutes(30), 'received_at' => now(), 'error_code' => '131049', 'error_title' => 'SECRET META TITLE', 'raw' => '{"secret":"RAW_EVENT_PAYLOAD"}', 'dedupe_key' => hash('sha256', 'failed'.$failed->id)]);

        $forbidden = ['wamid.', 'SECRETWAMID', 'SECRETFAILED', '131049', 'SECRET META', 'SECRET MESSAGE', 'SECRET PARAM', 'appointment_reminder_clinic_secret_v9', 'utility_secret_price', 'PMP_SECRET', 'RAW_EVENT_PAYLOAD', '***654', 'wa.me'];
        $phoneForms = ['96170987654', '70987654', '70 987 654', '+961 70'];

        $upcoming = remindersUpcoming($therapist)->assertSee('Rana Saleh')->assertSee('Delivered');
        $past = remindersPast($therapist)->assertSee('Rana Saleh')->assertSee('Not delivered');

        // html() carries Livewire's snapshot too.
        foreach ([$upcoming->html(), $past->html(), (string) json_encode($upcoming->snapshot), (string) json_encode($past->snapshot)] as $output) {
            foreach ([...$forbidden, ...$phoneForms] as $needle) {
                expect($output)->not->toContain($needle);
            }
        }
    });

    it('has no inline styles or breakpoint utilities', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageAppointment($therapist, remindersPagePatient($therapist), ['reminder_job_id' => (string) Str::uuid()]);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Hist', 'Row'), ['appointment_date' => '2026-11-11']);

        foreach ([[remindersUpcoming($therapist), false], [remindersPast($therapist), true]] as [$component, $hasTracker]) {
            $markup = remindersPageMarkup($component);

            expect($markup)->not->toContain('style=')
                ->and($markup)->not->toMatch('/\b(sm|md|lg|xl):[a-z]/')
                ->and(str_contains($markup, 'rm-tracker'))->toBe($hasTracker);
        }

        foreach (['reminders.blade.php', 'reminders/partials/list.blade.php', 'reminders/partials/tracker.blade.php', 'reminders/partials/empty-state.blade.php', 'reminders/partials/filters.blade.php', 'reminders/partials/progress.blade.php'] as $view) {
            expect(file_get_contents(resource_path('views/filament/physio/pages/'.$view)))
                ->not->toContain('style=')
                ->not->toMatch('/\b(sm|md|lg|xl):[a-z]/');
        }

        expect(file_get_contents(resource_path('views/filament/physio/partials/feature-lock-screen.blade.php')))->not->toContain('style=');
    });
});

describe('plan gating', function (): void {
    it('shows Starter the nav item and only the lock screen, with no reminder data and no reminder queries', function (): void {
        remindersPageBasicCatalogPlan();
        $therapist = remindersPageTherapist('starter');
        $patient = remindersPagePatient($therapist, 'Secret', 'Patientname');
        remindersPageAppointment($therapist, $patient);
        remindersPageMessage($therapist, $patient);
        $this->actingAs($therapist);

        expect(Reminders::shouldRegisterNavigation())->toBeTrue()
            ->and(Reminders::canAccess())->toBeTrue();

        $this->get(Reminders::getUrl(panel: 'physio'))
            ->assertOk()
            ->assertSee('WhatsApp reminders are on the Basic plan.')
            ->assertSee('Your reminder history is saved and comes back when you upgrade.')
            ->assertSee('Upgrade plan')
            ->assertSee(SubscriptionPage::getUrl(panel: 'physio'), false)
            ->assertDontSee('Secret Patientname');

        $component = null;
        $queries = remindersPageDataQueries(function () use (&$component): void {
            $component = Livewire::test(Reminders::class);
        });

        expect($queries)->toBe([])
            ->and($component->html())->not->toContain('Secret Patientname')
            ->and($component->html())->toContain('tl-feature-lock')
            ->and($component->html())->not->toContain('data-view=')
            ->and(json_encode($component->snapshot))->not->toContain('Secret');
    });

    it('refuses every Livewire call from a therapist without reminders on their plan', function (string $method, array $arguments): void {
        $therapist = remindersPageTherapist('starter');
        remindersPageMessage($therapist, remindersPagePatient($therapist));
        $this->actingAs($therapist);

        Livewire::test(Reminders::class)->call($method, ...$arguments)->assertForbidden();
    })->with([
        'setTab' => ['setTab', ['past']],
        'goToPage' => ['goToPage', [2]],
        'clearSearch' => ['clearSearch', []],
        'refresh' => ['$refresh', []],
        'set search' => ['$set', ['search', 'Rana']],
        'set tab' => ['$set', ['tab', 'past']],
        'set listPage' => ['$set', ['listPage', 2]],
        'setStatus' => ['setStatus', ['not_delivered']],
        'set status' => ['$set', ['status', 'read']],
    ]);

    it('locks on the next request after a downgrade, deletes nothing, and shows history again after an upgrade', function (): void {
        remindersPageBasicCatalogPlan();
        $therapist = remindersPageTherapist();
        $patient = remindersPagePatient($therapist, 'Kept', 'History');
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11']);
        remindersPageAppointment($therapist, $patient);
        $counts = static fn (): array => [
            'messages' => DB::table('appointment_reminder_messages')->count(),
            'appointments' => DB::table('appointment_schedules')->count(),
            'patients' => DB::table('patients')->count(),
        ];
        $before = $counts();

        remindersPast($therapist)->assertSee('Kept History');

        $subscription = Subscription::query()->where('therapist_id', $therapist->id)->firstOrFail();
        $basicPlanId = $subscription->plan_id;
        $starter = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::starterFeatures()]);
        $subscription->update(['plan_id' => $starter->id]);

        remindersPast($therapist)
            ->assertDontSee('Kept History')
            ->assertSee('Your reminder history is saved and comes back when you upgrade.');
        expect($counts())->toBe($before);

        $subscription->update(['plan_id' => $basicPlanId]);

        remindersPast($therapist)->assertSee('Kept History');
        expect($counts())->toBe($before);
    });

    it('refuses a Livewire call made after the plan lost reminders mid-session', function (): void {
        $therapist = remindersPageTherapist();
        $component = remindersPast($therapist);
        $starter = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::starterFeatures()]);
        Subscription::query()->where('therapist_id', $therapist->id)->update(['plan_id' => $starter->id]);

        $component->call('setTab', 'upcoming')->assertForbidden();
    });

    it('names no plan when no purchasable plan grants reminders', function (): void {
        $therapist = remindersPageTherapist('starter');

        remindersUpcoming($therapist)
            ->assertSee('WhatsApp reminders are not on your plan.')
            ->assertDontSee('WhatsApp reminders are on the')
            ->assertSee('Your reminder history is saved and comes back when you upgrade.');
    });

    it('redirects a hard-locked therapist like other pages and lets an in-grace one in', function (): void {
        $locked = remindersPageTherapist();
        $locked->therapistProfile->update(['subscription_ends_at' => now()->subDays(5)]);
        $this->actingAs($locked->fresh(['therapistProfile']));

        expect(Reminders::canAccess())->toBeFalse()
            ->and(Reminders::shouldRegisterNavigation())->toBeFalse();
        $this->get(Reminders::getUrl(panel: 'physio'))->assertRedirect();

        $grace = remindersPageTherapist();
        $grace->therapistProfile->update(['subscription_ends_at' => now()->subDay()]);
        $this->actingAs($grace->fresh(['therapistProfile']));

        expect(Reminders::canAccess())->toBeTrue();
        $this->get(Reminders::getUrl(panel: 'physio'))->assertOk()->assertSee('Upcoming');
    });
});

describe('status filters', function (): void {
    /**
     * Past reminders around the three-hour wait (now is 10:00, so the cutoff is 07:00), plus one
     * of every other label. Each anchor path of the wait (accepted_at, then sent_at, then
     * occurred_at) is covered.
     */
    function remindersPastAroundCutoff(User $therapist): void
    {
        $cutoff = now()->subHours((int) config('whatsapp_reminder_log.therapist_not_delivered_after_hours'));
        $sent = static fn (Carbon $at, array $more = []): array => ['status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'occurred_at' => $at, 'accepted_at' => $at, 'sent_at' => $at, ...$more];
        $rows = [
            'Just Under' => $sent($cutoff->copy()->addMinute()),
            'Exactly At' => $sent($cutoff->copy()),
            'Just Over' => $sent($cutoff->copy()->subMinute()),
            // No accepted_at: the wait runs from sent_at, then from occurred_at.
            'Sent Only' => $sent($cutoff->copy()->subMinute(), ['accepted_at' => null]),
            'Occurred Only' => $sent($cutoff->copy()->addMinute(), ['accepted_at' => null, 'sent_at' => null]),
            // accepted_at wins over a later sent_at.
            'Accepted First' => $sent($cutoff->copy()->subMinute(), ['sent_at' => $cutoff->copy()->addHour()]),
            'Has Failed' => ['status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()],
            'Got Delivered' => [],
            'Was Read' => ['status' => ReminderMessageStatus::Read, 'read_at' => now()],
        ];
        $day = 11;

        foreach ($rows as $name => $overrides) {
            [$first, $last] = explode(' ', $name);
            remindersPageMessage($therapist, remindersPagePatient($therapist, $first, $last), ['appointment_date' => sprintf('2026-11-%02d', $day--), ...$overrides]);
        }
    }

    it('lists exactly the Past rows whose label matches each filter, around the delivery wait', function (): void {
        $therapist = remindersPageTherapist();
        remindersPastAroundCutoff($therapist);

        // The fixture spans Nov 3 to Nov 11: past the default seven days.
        $all = remindersRowsByName(remindersPast($therapist, ['range' => 'all']));
        $labels = array_map(static fn (TherapistReminderRowData $row): string => $row->label->value, $all);

        expect($labels)->toBe([
            'Just Under' => 'sent',
            'Exactly At' => 'no_confirmation',
            'Just Over' => 'no_confirmation',
            'Sent Only' => 'no_confirmation',
            'Occurred Only' => 'sent',
            'Accepted First' => 'no_confirmation',
            'Has Failed' => 'not_delivered',
            'Got Delivered' => 'delivered',
            'Was Read' => 'read',
        ]);

        foreach (['not_delivered', 'no_confirmation', 'sent', 'delivered', 'read'] as $status) {
            $component = remindersPast($therapist, ['status' => $status, 'range' => 'all'])->assertSet('status', $status);
            $expected = array_keys(array_filter($labels, static fn (string $label): bool => $label === $status));
            $filters = collect($component->viewData('filters'))->keyBy('value');

            expect(array_keys(remindersRowsByName($component)))->toBe($expected)
                ->and($component->viewData('rows')->total())->toBe(count($expected))
                ->and($filters[$status]['count'])->toBe(count($expected))
                ->and($filters[$status]['active'])->toBeTrue()
                ->and($filters['']['count'])->toBe(9);
        }
    });

    it('lists exactly the Upcoming rows labelled Not delivered or No confirmation yet, and counts them apart', function (): void {
        $therapist = remindersPageTherapist();
        remindersEveryState($therapist);
        $stuck = now()->subHours(5);
        // No log row, or one that says no reminder went: the appointment's own marker decides.
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Marker', 'Stuck'), ['date' => '2026-11-14', 'time' => '09:00:00', 'reminder_sent_at' => $stuck]);
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Marker', 'Recent'), ['date' => '2026-11-14', 'time' => '10:00:00', 'reminder_sent_at' => now()->subHour()]);
        $rejected = remindersPageAppointment($therapist, $rejectedPatient = remindersPagePatient($therapist, 'Rejected', 'Stuck'), ['date' => '2026-11-14', 'time' => '11:00:00', 'reminder_sent_at' => $stuck]);
        remindersPageMessage($therapist, $rejectedPatient, ['appointment_schedule_id' => $rejected->id, 'appointment_date' => '2026-11-14', 'appointment_time' => '11:00:00', 'status' => ReminderMessageStatus::Rejected, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'rejected_at' => $stuck]);

        $all = remindersRowsByName(remindersUpcoming($therapist));
        $withLabel = static fn (TherapistReminderLabel $label): array => array_keys(array_filter($all, static fn (TherapistReminderRowData $row): bool => $row->label === $label));

        expect($withLabel(TherapistReminderLabel::NotDelivered))->toBe(['Has Failed'])
            ->and($withLabel(TherapistReminderLabel::NoConfirmation))->toBe(['Sent Stuck', 'Marker Stuck', 'Rejected Stuck'])
            ->and($all['Marker Recent']->label)->toBe(TherapistReminderLabel::Sent);

        foreach ([[TherapistReminderLabel::NotDelivered, 1], [TherapistReminderLabel::NoConfirmation, 3]] as [$label, $count]) {
            $filtered = remindersUpcoming($therapist, ['status' => $label->value])->assertSet('status', $label->value);
            $filters = $filtered->viewData('filters');

            expect(array_keys(remindersRowsByName($filtered)))->toBe($withLabel($label))
                ->and(array_column($filters, 'value'))->toBe(['', 'not_delivered', 'no_confirmation'])
                ->and(array_column($filters, 'label'))->toBe(['All', 'Not delivered', 'No confirmation'])
                ->and(array_column($filters, 'count'))->toBe([null, 1, 3])
                ->and(array_column($filters, 'alert'))->toBe([false, true, false])
                ->and(array_column($filters, 'warn'))->toBe([false, false, true])
                ->and($filtered->viewData('rows')->total())->toBe($count);
        }

        remindersUpcoming($therapist)
            ->assertSeeHtml('data-filter="not_delivered"')
            ->assertSeeHtml('data-filter="no_confirmation"')
            ->assertSeeHtml('rm-filter--alert')
            ->assertSeeHtml('rm-filter--warn');
    });

    it('shows the Upcoming filters when only No confirmation yet has rows', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageAppointment($therapist, remindersPagePatient($therapist), ['date' => '2026-11-13', 'reminder_sent_at' => now()->subHours(5)]);

        $component = remindersUpcoming($therapist);

        expect(collect($component->viewData('filters'))->pluck('count', 'value')->all())->toBe(['' => null, 'not_delivered' => 0, 'no_confirmation' => 1]);
        $component->assertSeeHtml('rm-filter--warn')->assertDontSeeHtml('rm-filter--alert');
    });

    it('shows no Upcoming filter while nothing is Not delivered or unconfirmed', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageAppointment($therapist, remindersPagePatient($therapist), ['reminder_job_id' => (string) Str::uuid()]);

        $component = remindersUpcoming($therapist);

        expect($component->viewData('filters'))->toBe([]);
        $component->assertDontSeeHtml('rm-filters');
    });

    it('counts with the search and without the active status', function (): void {
        $therapist = remindersPageTherapist();
        remindersPastAroundCutoff($therapist);

        $counts = static fn (array $query): array => collect(remindersPast($therapist, ['range' => 'all', ...$query])->viewData('filters'))->pluck('count', 'value')->all();

        expect($counts([]))->toBe(['' => 9, 'not_delivered' => 1, 'no_confirmation' => 4, 'sent' => 2, 'delivered' => 1, 'read' => 1])
            ->and($counts(['status' => 'read']))->toBe(['' => 9, 'not_delivered' => 1, 'no_confirmation' => 4, 'sent' => 2, 'delivered' => 1, 'read' => 1])
            // "Just Under" and "Just Over" match "just".
            ->and($counts(['q' => 'just']))->toBe(['' => 2, 'not_delivered' => 0, 'no_confirmation' => 1, 'sent' => 1, 'delivered' => 0, 'read' => 0])
            ->and($counts(['q' => 'just', 'status' => 'no_confirmation']))->toBe(['' => 2, 'not_delivered' => 0, 'no_confirmation' => 1, 'sent' => 1, 'delivered' => 0, 'read' => 0])
            ->and($counts(['q' => 'failed']))->toBe(['' => 1, 'not_delivered' => 1, 'no_confirmation' => 0, 'delivered' => 0, 'read' => 0]);
    });

    it('hides the Sent filter at zero unless it is the one chosen', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist), ['appointment_date' => '2026-11-11']);

        remindersPast($therapist)
            ->assertSeeHtml('data-filter="all"')
            ->assertSeeHtml('data-filter="not_delivered"')
            ->assertSeeHtml('data-filter="no_confirmation"')
            ->assertSeeHtml('data-filter="delivered"')
            ->assertSeeHtml('data-filter="read"')
            ->assertDontSeeHtml('data-filter="sent"')
            ->assertDontSeeHtml('rm-filter--alert')
            ->assertDontSeeHtml('rm-filter--warn');

        remindersPast($therapist, ['status' => 'sent'])
            ->assertSeeHtml('data-filter="sent"')
            ->assertSeeHtml('data-empty="filter"')
            ->assertSee('No reminders with this status')
            ->assertSee('Show all')
            ->call('setStatus', '')
            ->assertSet('status', '')
            ->assertDontSeeHtml('data-empty=');
    });

    it('marks the chosen filter as pressed', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist), ['appointment_date' => '2026-11-11']);

        $markup = remindersPageMarkup(remindersPast($therapist, ['status' => 'delivered']));

        expect($markup)->toMatch('/data-filter="delivered"\s+aria-pressed="true"/')
            ->and($markup)->toMatch('/data-filter="all"\s+aria-pressed="false"/')
            // One status button and one date range button.
            ->and(preg_match_all('/data-filter="[^"]+"\s+aria-pressed="true"/', $markup))->toBe(1)
            ->and(preg_match_all('/data-range="[^"]+"\s+aria-pressed="true"/', $markup))->toBe(1)
            ->and(substr_count($markup, 'aria-pressed="true"'))->toBe(2);
    });

    it('drops a status the tab cannot filter by', function (): void {
        $therapist = remindersPageTherapist();

        remindersPast($therapist, ['status' => 'bogus'])->assertSet('status', '');
        remindersPast($therapist, ['status' => 'scheduled'])->assertSet('status', '');
        remindersUpcoming($therapist, ['status' => 'delivered'])->assertSet('status', '');
        remindersUpcoming($therapist, ['status' => 'not_delivered'])->assertSet('status', 'not_delivered');
        remindersUpcoming($therapist, ['status' => 'no_confirmation'])->assertSet('status', 'no_confirmation');
        remindersPast($therapist, ['status' => 'no_confirmation'])->assertSet('status', 'no_confirmation');
        remindersPast($therapist)->set('status', 'nope')->assertSet('status', '');
        remindersUpcoming($therapist)->call('setStatus', 'read')->assertSet('status', '');
    });
});

describe('date range', function (): void {
    /**
     * Past reminders 1, 5, 6, 10, 20 and 40 days before now (Thu Nov 12, 10:00), at 14:30 except
     * the edge ones, which sit just inside and just outside seven days by the minute.
     */
    function remindersPastAcrossDays(User $therapist): void
    {
        $rows = [
            'One Day' => ['appointment_date' => '2026-11-11'],
            'Five Days' => ['appointment_date' => '2026-11-07', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()],
            // Exactly seven days ago at 10:00 is in; 09:59 that day is out.
            'Edge In' => ['appointment_date' => '2026-11-05', 'appointment_time' => '10:00:00'],
            'Edge Out' => ['appointment_date' => '2026-11-05', 'appointment_time' => '09:59:00'],
            'Twenty Days' => ['appointment_date' => '2026-10-23', 'status' => ReminderMessageStatus::Read, 'read_at' => now()],
            'Forty Days' => ['appointment_date' => '2026-10-03', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()],
        ];

        foreach ($rows as $name => $overrides) {
            [$first, $last] = explode(' ', $name);
            remindersPageMessage($therapist, remindersPagePatient($therapist, $first, $last), $overrides);
        }
    }

    it('shows the last seven days by default, and 30 days or all dates on request', function (): void {
        $therapist = remindersPageTherapist();
        remindersPastAcrossDays($therapist);
        // No appointment date snapshot: it cannot be placed in a range, so All only.
        remindersPageMessage($therapist, null, ['appointment_date' => null, 'appointment_time' => null, 'patient_name' => 'No Date']);

        $default = remindersPast($therapist)->assertSet('range', '7');
        $month = remindersPast($therapist, ['range' => '30'])->assertSet('range', '30');
        $all = remindersPast($therapist, ['range' => 'all'])->assertSet('range', 'all');

        expect(array_keys(remindersRowsByName($default)))->toBe(['One Day', 'Five Days', 'Edge In'])
            ->and(array_keys(remindersRowsByName($month)))->toBe(['One Day', 'Five Days', 'Edge In', 'Edge Out', 'Twenty Days'])
            ->and(array_keys(remindersRowsByName($all)))->toBe(['One Day', 'Five Days', 'Edge In', 'Edge Out', 'Twenty Days', 'Forty Days', 'No Date'])
            ->and(array_column($default->viewData('ranges'), 'value'))->toBe(['7', '30', 'all'])
            ->and(array_column($default->viewData('ranges'), 'label'))->toBe(['Last 7 days', 'Last 30 days', 'All'])
            ->and(array_column($default->viewData('ranges'), 'active'))->toBe([true, false, false]);

        expect(remindersPageMarkup($month))->toMatch('/data-range="30"\s+aria-pressed="true"/')
            ->and(remindersPageMarkup($month))->toMatch('/data-range="7"\s+aria-pressed="false"/');

        $default->call('setRange', 'all')->assertSet('range', 'all');
        expect($default->viewData('rows')->total())->toBe(7);
    });

    it('counts every status chip in the same range as the list', function (): void {
        $therapist = remindersPageTherapist();
        remindersPastAcrossDays($therapist);

        $counts = static fn (array $query): array => collect(remindersPast($therapist, $query)->viewData('filters'))->pluck('count', 'value')->all();

        expect($counts([]))->toBe(['' => 3, 'not_delivered' => 1, 'no_confirmation' => 0, 'delivered' => 2, 'read' => 0])
            ->and($counts(['range' => '30']))->toBe(['' => 5, 'not_delivered' => 1, 'no_confirmation' => 0, 'delivered' => 3, 'read' => 1])
            ->and($counts(['range' => 'all']))->toBe(['' => 6, 'not_delivered' => 2, 'no_confirmation' => 0, 'delivered' => 3, 'read' => 1])
            ->and($counts(['range' => 'all', 'status' => 'not_delivered']))->toBe(['' => 6, 'not_delivered' => 2, 'no_confirmation' => 0, 'delivered' => 3, 'read' => 1])
            ->and(remindersPast($therapist, ['status' => 'not_delivered'])->viewData('rows')->total())->toBe(1)
            ->and(remindersPast($therapist, ['status' => 'not_delivered', 'range' => 'all'])->viewData('rows')->total())->toBe(2);
    });

    it('falls back to seven days for any other range value', function (string $value): void {
        $therapist = remindersPageTherapist();
        remindersPastAcrossDays($therapist);

        $component = remindersPast($therapist, ['range' => $value])->assertSet('range', '7');

        expect($component->viewData('rows')->total())->toBe(3);
        $component->set('range', 'bogus')->assertSet('range', '7');
        $component->call('setRange', '365')->assertSet('range', '7');
    })->with(['bogus' => 'bogus', 'fourteen' => '14', 'empty' => '', 'upper case' => 'ALL']);

    it('has no date range on Upcoming', function (): void {
        $therapist = remindersPageTherapist();
        // Weeks ahead: Upcoming is never cut by a range.
        remindersPageAppointment($therapist, remindersPagePatient($therapist), ['date' => '2026-12-30', 'reminder_job_id' => (string) Str::uuid()]);

        $component = remindersUpcoming($therapist, ['range' => '7']);

        expect($component->viewData('ranges'))->toBe([])
            ->and($component->viewData('rows')->total())->toBe(1);
        $component->assertDontSeeHtml('rm-range');
    });

    it('says when the range is empty and offers to show all dates in one click', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Old', 'Visit'), ['appointment_date' => '2026-10-03']);

        $component = remindersPast($therapist)
            ->assertSeeHtml('data-empty="range"')
            ->assertSee('No reminders in the last 7 days')
            ->assertSeeHtml('data-action="show-all-dates"')
            ->assertSee('Show all')
            ->assertDontSee('Old Visit');

        remindersPast($therapist, ['range' => '30'])->assertSee('No reminders in the last 30 days');

        $component->call('setRange', 'all')
            ->assertSet('range', 'all')
            ->assertDontSeeHtml('data-empty=')
            ->assertSee('Old Visit');

        // A search or status with nothing in the range also offers all dates; with All it has nothing to offer.
        remindersPast($therapist, ['q' => 'Old'])->assertSeeHtml('data-empty="search"')->assertSee('Search all dates');
        remindersPast($therapist, ['status' => 'delivered'])->assertSeeHtml('data-empty="filter"')->assertSee('Show all dates');
        remindersPast($therapist, ['range' => 'all', 'q' => 'Nobody'])->assertSeeHtml('data-empty="search"')->assertDontSeeHtml('data-action="show-all-dates"');
    });

    it('keeps the plain Past empty state when there is no history at all, in any range', function (): void {
        $therapist = remindersPageTherapist();

        remindersPast($therapist, ['range' => 'all'])->assertSeeHtml('data-empty="past"');
        remindersPast($therapist)->assertSeeHtml('data-empty="past"')->assertDontSeeHtml('data-empty="range"');
    });
});

describe('row details', function (): void {
    it('opens each Past timeline with a disclosure button tied to its own detail row', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Rana', 'Saleh'), ['appointment_date' => '2026-11-11']);
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'Karim', 'Bitar'), ['appointment_date' => '2026-11-10']);

        $component = remindersPast($therapist);
        $markup = remindersPageMarkup($component);
        $keys = array_map(static fn (TherapistReminderRowData $row): string => $row->rowKey, remindersRows($component));

        preg_match_all('/aria-controls="([^"]+)"/', $markup, $controls);

        expect(substr_count($markup, 'class="rm-toggle"'))->toBe(2)
            ->and(substr_count($markup, 'aria-expanded="false"'))->toBe(2)
            ->and($markup)->toContain('x-bind:aria-expanded="open.toString()"')
            ->and($markup)->toContain('aria-label="Timeline for Rana Saleh"')
            ->and($controls[1])->toBe(array_map(static fn (string $key): string => 'rm-detail-'.$key, $keys))
            ->and(array_unique($keys))->toHaveCount(2);

        foreach ($controls[1] as $id) {
            expect(substr_count($markup, 'id="'.$id.'"'))->toBe(1)
                ->and($markup)->toContain('wire:key="rm-'.substr($id, strlen('rm-detail-')).'"');
        }

        // Stable across renders, and no raw id in it.
        expect(array_map(static fn (TherapistReminderRowData $row): string => $row->rowKey, remindersRows(remindersPast($therapist))))->toBe($keys);

        foreach ($keys as $key) {
            expect($key)->toMatch('/^[0-9a-f]{12}$/');
        }
    });

    it('groups Upcoming by day and says when a scheduled reminder goes out', function (): void {
        $therapist = remindersPageTherapist();
        // Armed, no row, more than a day ahead: the exact planned time.
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Armed', 'Later'), ['date' => '2026-11-14', 'time' => '11:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        // Armed later today: inside the last 24 hours, so only "soon".
        remindersPageAppointment($therapist, remindersPagePatient($therapist, 'Armed', 'Today'), ['date' => '2026-11-12', 'time' => '15:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        // Queued row tomorrow.
        $queued = remindersPageAppointment($therapist, $queuedPatient = remindersPagePatient($therapist, 'Queued', 'Tomorrow'), ['date' => '2026-11-13', 'time' => '09:30:00', 'reminder_job_id' => (string) Str::uuid()]);
        remindersPageMessage($therapist, $queuedPatient, ['appointment_schedule_id' => $queued->id, 'appointment_date' => '2026-11-13', 'appointment_time' => '09:30:00', 'status' => ReminderMessageStatus::Queued, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null]);
        // Delivered, next year.
        $far = remindersPageAppointment($therapist, $farPatient = remindersPagePatient($therapist, 'Next', 'Year'), ['date' => '2027-01-05', 'time' => '08:00:00', 'reminder_sent_at' => now()->subHour()]);
        remindersPageMessage($therapist, $farPatient, ['appointment_schedule_id' => $far->id, 'appointment_date' => '2027-01-05', 'appointment_time' => '08:00:00']);

        $component = remindersUpcoming($therapist);
        $rows = remindersRowsByName($component);
        $markup = remindersPageMarkup($component);

        expect(array_map(static fn (TherapistReminderRowData $row): ?string => $row->dayLabel, $rows))->toBe([
            'Armed Today' => 'Today · Thu, Nov 12',
            'Queued Tomorrow' => 'Tomorrow · Fri, Nov 13',
            'Armed Later' => 'Sat, Nov 14',
            'Next Year' => 'Tue, Jan 5, 2027',
        ])
            ->and(array_map(static fn (TherapistReminderRowData $row): ?string => $row->sendsAtLabel, $rows))->toBe([
                'Armed Today' => 'Sending soon',
                'Queued Tomorrow' => 'Sending soon',
                'Armed Later' => 'Sends Fri, Nov 13 at 11:00 AM',
                'Next Year' => null,
            ])
            ->and($rows['Next Year']->latestEventLabel)->toBe('Delivered · Nov 12, 9:00 AM')
            ->and($rows['Armed Later']->appointmentTimeLabel)->toBe('11:00 AM')
            ->and($rows['Armed Later']->label->tone())->toBe('neutral')
            ->and(substr_count($markup, 'class="rm-group"'))->toBe(4)
            ->and($markup)->toContain('scope="colgroup">Today · Thu, Nov 12</th>')
            ->and($markup)->toContain('Sends Fri, Nov 13 at 11:00 AM')
            ->and($markup)->toContain('rm-chip--neutral')
            ->and($markup)->toContain('wire:key="rm-day-2026-11-14"');
    });

    it('isolates a right-to-left name', function (): void {
        $therapist = remindersPageTherapist();
        remindersPageMessage($therapist, remindersPagePatient($therapist, 'رنا', 'صالح'), ['appointment_date' => '2026-11-11']);

        $markup = remindersPageMarkup(remindersPast($therapist));

        expect($markup)->toMatch('/class="rm-name" dir="auto"[^>]*><bdi>رنا صالح<\/bdi>/u');
    });

    it('links the name to the patient profile only for a patient who is still the therapist own', function (): void {
        $therapist = remindersPageTherapist();
        $other = remindersPageTherapist();
        $owned = remindersPagePatient($therapist, 'Own', 'Patient');
        $removed = remindersPagePatient($therapist, 'Removed', 'Patient');
        $foreign = remindersPagePatient($other, 'Foreign', 'Patient');
        // Past rows.
        remindersPageMessage($therapist, $owned, ['appointment_date' => '2026-11-11']);
        remindersPageMessage($therapist, $removed, ['appointment_date' => '2026-11-10']);
        remindersPageMessage($therapist, $foreign, ['appointment_date' => '2026-11-09', 'patient_name' => 'Foreign Patient']);
        remindersPageMessage($therapist, null, ['appointment_date' => '2026-11-08', 'patient_name' => 'Nobody Linked']);
        // Upcoming rows, sent an hour ago.
        foreach ([[$owned, '09:00:00'], [$removed, '10:00:00'], [$foreign, '11:00:00']] as [$patient, $time]) {
            remindersPageAppointment($therapist, $patient, ['date' => '2026-11-13', 'time' => $time, 'reminder_sent_at' => now()->subHour()]);
        }
        $removed->delete();

        $decoded = static function (?string $url): ?int {
            if ($url === null) {
                return null;
            }

            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return \App\Core\Support\EncryptedId::decode((string) $query['patient_id']);
        };

        foreach ([remindersPast($therapist), remindersUpcoming($therapist)] as $component) {
            $links = array_map(static fn (TherapistReminderRowData $row): ?int => $decoded($row->patientUrl), remindersRowsByName($component));
            $markup = remindersPageMarkup($component);

            expect($links['Own Patient'])->toBe($owned->id)
                ->and($links['Removed Patient'])->toBeNull()
                ->and($links['Foreign Patient'])->toBeNull()
                ->and(substr_count($markup, 'href="'.\App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio')))->toBe(1)
                ->and($markup)->not->toContain('tel:');
        }

        expect(remindersRowsByName(remindersPast($therapist))['Nobody Linked']->patientUrl)->toBeNull();
    });

    it('offers to open the patient next to a Not delivered hint', function (): void {
        $therapist = remindersPageTherapist();
        $patient = remindersPagePatient($therapist);
        remindersPageMessage($therapist, $patient, ['appointment_date' => '2026-11-11', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()]);

        $markup = remindersPageMarkup(remindersPast($therapist));

        // Livewire puts its block comments between the two.
        expect($markup)->toMatch('/<p class="rm-hint">The patient did not receive this reminder.<\/p>(?:\s|<!--.*?-->)*<a class="rm-action" href="[^"]+" wire:navigate>Open patient<\/a>/');
    });
});

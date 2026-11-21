<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Interface\Repositories\ITherapistReminderReadRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\IncomeStatementTransactionsTable;
use App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab;
use App\Filament\Physio\Livewire\PhysioSettingsLocationsTab;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Reminders;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionAssignedTemplates;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use App\Filament\Physio\Patients\Livewire\SessionPaymentModal;
use App\Filament\Physio\Patients\Livewire\SessionTreatmentSection;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;

function crossTenantIdorPhysio(string $emailPrefix): array
{
    $user = User::factory()->therapist()->create([
        'email' => $emailPrefix.'-'.uniqid().'@theralink.test',
    ]);

    $profile = TherapistProfile::factory()
        ->physicalTherapist()
        ->withDefaultLocation()
        ->create(['user_id' => $user->id]);

    return [$user, $profile];
}

function crossTenantIdorPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

// ─────────────────────────────────────────────────────────────────────────────
// Appointments IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Appointments cross-tenant IDOR protection', function (): void {
    it('prevents an intruder from mutating or deleting another therapists appointment via detail actions', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-appt');
        [$intruder] = crossTenantIdorPhysio('intruder-appt');

        $patient = crossTenantIdorPatient($owner);
        $appt = AppointmentSchedule::create([
            'therapist_id' => $owner->id,
            'patient_id' => $patient->id,
            'date' => '2026-06-20',
            'time' => '10:00:00',
            'duration' => 60,
            'status' => AppointmentStatus::Scheduled,
            'type' => AppointmentType::Initial,
            'location_type' => AppointmentLocationType::Clinic,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(Appointments::class);

        // Try complete
        $test->call('completeAppointment', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try cancel
        $test->call('cancelAppointment', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try mark no-show
        $test->call('markNoShow', $appt->id);
        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        // Try delete
        $test->call('deleteAppointment', $appt->id);
        expect(AppointmentSchedule::find($appt->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $appt))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $appt))->toBeTrue();
    });

    it('prevents an intruder from drag-rescheduling or resizing another therapists appointment from calendar', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-drag');
        [$intruder] = crossTenantIdorPhysio('intruder-drag');

        $patient = crossTenantIdorPatient($owner);
        $appt = AppointmentSchedule::create([
            'therapist_id' => $owner->id,
            'patient_id' => $patient->id,
            'date' => '2026-06-20',
            'time' => '10:00:00',
            'duration' => 60,
            'status' => AppointmentStatus::Scheduled,
            'type' => AppointmentType::Initial,
            'location_type' => AppointmentLocationType::Clinic,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(Appointments::class);

        $rescheduled = $test->instance()->rescheduleFromCalendar($appt->id, '2026-06-25', '14:00');
        expect($rescheduled)->toBeFalse()
            ->and($appt->fresh()->date->format('Y-m-d'))->toBe('2026-06-20');

        $resized = $test->instance()->resizeFromCalendar($appt->id, '2026-06-25', '14:00', 90);
        expect($resized)->toBeFalse()
            ->and($appt->fresh()->duration)->toBe(60);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Finance IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Finance cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from editing or deleting another therapists transaction', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-tx');
        [$intruder] = crossTenantIdorPhysio('intruder-tx');

        $category = TransactionCategory::create([
            'therapist_id' => $owner->id,
            'type' => 'income',
            'name' => 'Owner Fee',
        ]);

        $tx = Transaction::create([
            'therapist_id' => $owner->id,
            'transaction_category_id' => $category->id,
            'type' => 'income',
            'description' => 'Original Fee',
            'amount' => '150.00',
            'transaction_date' => '2026-06-15',
        ]);

        $this->actingAs($intruder);

        // Edit transaction fails with 403
        Livewire::test(IncomeStatementTransactionsTable::class)
            ->call('submitEditTransactionFromClient', $tx->id, [
                'type' => 'income',
                'transactionCategoryId' => (string) $category->id,
                'description' => 'Hacked',
                'amount' => '999.00',
                'transactionDate' => '2026-06-16',
            ])
            ->assertForbidden();

        expect($tx->fresh()->amount)->toBe('150.00');

        // Delete transaction fails with 403
        Livewire::test(IncomeStatementTransactionsTable::class)
            ->call('openDeleteModal', $tx->id)
            ->call('deleteTransaction')
            ->assertForbidden();

        expect(Transaction::find($tx->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $tx))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $tx))->toBeTrue();
    });

    it('forbids an intruder from updating or deleting another therapists custom category', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-cat');
        [$intruder] = crossTenantIdorPhysio('intruder-cat');

        $category = TransactionCategory::create([
            'therapist_id' => $owner->id,
            'type' => 'expense',
            'name' => 'Owner Custom Expense',
        ]);

        $this->actingAs($intruder);

        // Update category fails with 403
        Livewire::test(PhysioSettingsCategoriesTab::class)
            ->call('setCategoryFilterType', 'expense')
            ->set('categoryFormData', [
                'id' => $category->id,
                'name' => 'Intruder Expense Rename',
                'type' => 'expense',
            ])
            ->call('saveCategoryForm')
            ->assertForbidden();

        expect($category->fresh()->name)->toBe('Owner Custom Expense');

        // Delete category fails with 403
        Livewire::test(PhysioSettingsCategoriesTab::class)
            ->call('setCategoryFilterType', 'expense')
            ->call('deleteCustomCategory', $category->id)
            ->assertForbidden();

        expect(TransactionCategory::find($category->id))->not->toBeNull();

        // Direct Gate assertion
        expect(Gate::forUser($intruder)->denies('update', $category))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $category))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Cases & Sessions IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Cases and Sessions cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from mounting case detail or session panel for another therapists patient', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-case');
        [$intruder] = crossTenantIdorPhysio('intruder-case');

        $patient = crossTenantIdorPatient($owner);
        $case = Injury::factory()->forPatient($patient)->create([
            'therapist_id' => $owner->id,
            'title' => 'Anterior Cruciate Ligament Sprain',
        ]);

        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $owner->id,
            'session_date' => '2026-06-10',
            'duration_minutes' => 45,
            'pain_level_before' => 6,
            'pain_level_after' => 3,
        ]);

        $this->actingAs($intruder);

        // PatientCaseDetail mount forbidden
        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode($patient->id),
            'case_id' => EncryptedId::encode($case->id),
        ])->test(PatientCaseDetail::class)->assertForbidden();

        // CaseSessionPanel mount forbidden
        Livewire::test(CaseSessionPanel::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionPaymentModal mount forbidden
        Livewire::test(SessionPaymentModal::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionExerciseLogModal mount forbidden
        Livewire::test(SessionExerciseLogModal::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionTreatmentSection mount forbidden
        Livewire::test(SessionTreatmentSection::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // SessionAssignedTemplates mount forbidden
        Livewire::test(SessionAssignedTemplates::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'sessionId' => $session->id,
        ])->assertForbidden();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('close', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('reopen', $case))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('view', $session))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $session))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $session))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Medical History IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Medical History cross-tenant IDOR protection', function (): void {
    it('forbids an intruder from mounting medical history for another therapists patient', function (): void {
        [$owner] = crossTenantIdorPhysio('owner-med');
        [$intruder] = crossTenantIdorPhysio('intruder-med');

        $patient = crossTenantIdorPatient($owner);

        $this->actingAs($intruder);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientMedicalHistory::class)
            ->assertForbidden();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('unlink', $patient))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $patient))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Settings & Clinic Locations IDOR
// ─────────────────────────────────────────────────────────────────────────────

describe('Settings and Locations cross-tenant IDOR protection', function (): void {
    it('prevents an intruder from updating or deleting another therapists clinic location', function (): void {
        [$owner, $ownerProfile] = crossTenantIdorPhysio('owner-loc');
        [$intruder] = crossTenantIdorPhysio('intruder-loc');

        $location = TherapistLocation::create([
            'therapist_profile_id' => $ownerProfile->id,
            'name' => 'Owner Private Clinic',
            'address' => '100 Medical Blvd',
            'phone' => '+9611234567',
            'is_default' => false,
        ]);

        $this->actingAs($intruder);

        $test = Livewire::test(PhysioSettingsLocationsTab::class);

        // Calling deleteLocation fails to find and does not delete
        $test->call('deleteLocation', $location->id, app(TherapistLocationService::class));
        expect(TherapistLocation::find($location->id))->not->toBeNull();

        // Direct Gate assertions
        expect(Gate::forUser($intruder)->denies('view', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('delete', $location))->toBeTrue()
            ->and(Gate::forUser($intruder)->denies('update', $ownerProfile))->toBeTrue();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Reminders IDOR
// ─────────────────────────────────────────────────────────────────────────────

/**
 * A Basic-plan therapist with one named patient, one appointment today with a delivered reminder
 * (Upcoming), and one delivered reminder for yesterday (Past).
 *
 * @return array{0: User, 1: Patient, 2: AppointmentReminderMessage}
 */
function crossTenantIdorReminderOwner(string $emailPrefix, string $first, string $last): array
{
    [$therapist] = crossTenantIdorPhysio($emailPrefix);
    assignTherapistBasicAutomationPlan($therapist);
    $patient = crossTenantIdorPatient($therapist);
    $patient->user->forceFill(['first_name' => $first, 'middle_name' => null, 'last_name' => $last, 'phone' => '+96170'.random_int(100000, 999999)])->save();

    $appointment = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now('Asia/Beirut')->toDateString(),
        'time' => '15:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'status' => AppointmentStatus::Scheduled,
        'type' => AppointmentType::Initial,
        'location_type' => AppointmentLocationType::Clinic,
        'reminder_sent_at' => now(),
    ]);

    $message = AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'appointment_schedule_id' => $appointment->id,
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'patient_name' => $first.' '.$last,
        'recipient_user_id' => $patient->user_id,
        'recipient_kind' => 'patient',
        'recipient_name' => $first.' '.$last,
        'appointment_date' => $appointment->date->toDateString(),
        'appointment_time' => '15:00:00',
        'appointment_timezone' => 'Asia/Beirut',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => now()->subHour(),
        'accepted_at' => now()->subHour(),
        'delivered_at' => now()->subMinutes(50),
    ]);

    // A reminder for an appointment yesterday, whose appointment was since deleted: the Past tab.
    AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'appointment_schedule_id' => null,
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'patient_name' => $first.' '.$last,
        'recipient_user_id' => $patient->user_id,
        'recipient_kind' => 'patient',
        'recipient_name' => $first.' '.$last,
        'appointment_date' => now('Asia/Beirut')->subDay()->toDateString(),
        'appointment_time' => '15:00:00',
        'appointment_timezone' => 'Asia/Beirut',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => now()->subDays(2),
        'accepted_at' => now()->subDays(2),
        'delivered_at' => now()->subDays(2),
    ]);

    return [$therapist, $patient->fresh('user'), $message];
}

describe('Reminders cross-tenant IDOR protection', function (): void {
    beforeEach(function (): void {
        config(['app.timezone' => 'Asia/Beirut']);
        Carbon::setTestNow(Carbon::create(2026, 11, 12, 10, 0, 0, 'Asia/Beirut'));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('shows a therapist only their own reminders in both tabs, even when searching another therapists patient', function (): void {
        [$owner] = crossTenantIdorReminderOwner('owner-rem', 'Alice', 'Owner');
        [$intruder] = crossTenantIdorReminderOwner('intruder-rem', 'Bruno', 'Intruder');

        $this->actingAs($owner);

        foreach ([['tab' => 'upcoming'], ['tab' => 'past']] as $query) {
            $tab = Livewire::withQueryParams($query)->test(Reminders::class)
                ->assertSee('Alice Owner')
                ->assertDontSee('Bruno Intruder');

            expect($tab->viewData('rows')->total())->toBe(1);

            $search = Livewire::withQueryParams([...$query, 'q' => 'Bruno'])->test(Reminders::class)
                ->assertDontSee('Bruno Intruder');

            expect($search->viewData('rows')->total())->toBe(0);
        }

        // Forged state from the browser still reads only the signed-in therapist's rows.
        Livewire::withQueryParams(['tab' => 'upcoming'])->test(Reminders::class)
            ->set('listPage', 99)
            ->assertDontSee('Bruno Intruder')
            ->set('tab', 'past')
            ->assertDontSee('Bruno Intruder')
            ->call('goToPage', 2)
            ->assertDontSee('Bruno Intruder')
            ->set('search', 'Intruder')
            ->assertDontSee('Bruno Intruder')
            ->set('status', 'not_delivered')
            ->assertDontSee('Bruno Intruder')
            ->call('setStatus', 'delivered')
            ->assertDontSee('Bruno Intruder');

        // A forged status in the URL, on either tab, still reads only the owner's own rows.
        foreach (['upcoming', 'past'] as $tab) {
            foreach (['delivered', 'not_delivered', 'bogus'] as $status) {
                Livewire::withQueryParams(['tab' => $tab, 'status' => $status])->test(Reminders::class)
                    ->assertDontSee('Bruno Intruder');
            }
        }

        $repository = app(ITherapistReminderReadRepository::class);
        $names = static function (iterable $rows): string {
            $text = '';

            foreach ($rows as $row) {
                $text .= ' '.$row->first_name.' '.$row->last_name.' '.$row->cur_patient_name.' '.$row->patient_name;
            }

            return $text;
        };

        foreach ([[$owner, 'Bruno', 'Alice'], [$intruder, 'Alice', 'Bruno']] as [$therapist, $other, $self]) {
            $upcoming = $names($repository->paginateUpcoming((int) $therapist->id, '2026-11-12', '10:00:00', '', 1, 50));
            $past = $names($repository->paginatePast((int) $therapist->id, '2026-11-12', '10:00:00', '', 1, 50));
            $searched = $names($repository->paginateUpcoming((int) $therapist->id, '2026-11-12', '10:00:00', $other, 1, 50))
                .$names($repository->paginatePast((int) $therapist->id, '2026-11-12', '10:00:00', $other, 1, 50));

            expect($upcoming)->toContain($self)->not->toContain($other)
                ->and($past)->toContain($self)->not->toContain($other)
                ->and($searched)->not->toContain($other);
        }

        expect(method_exists(Reminders::class, 'loadDetails'))->toBeFalse();
    });

    it('never links a therapist to another therapists patient, even from a row that names that patient', function (): void {
        [$owner, $ownerPatient] = crossTenantIdorReminderOwner('owner-link', 'Alice', 'Owner');
        [$intruder] = crossTenantIdorReminderOwner('intruder-link', 'Bruno', 'Intruder');

        // A row of the intruder's that points at the owner's patient (bad data, or a forged write).
        AppointmentReminderMessage::query()->create([
            'correlation_id' => (string) Str::uuid(),
            'source' => AppointmentReminderMessage::SOURCE_LIVE,
            'therapist_id' => $intruder->id,
            'patient_id' => $ownerPatient->id,
            'patient_name' => 'Crossed Row',
            'recipient_kind' => 'patient',
            'appointment_date' => now('Asia/Beirut')->subDays(3)->toDateString(),
            'appointment_time' => '15:00:00',
            'appointment_timezone' => 'Asia/Beirut',
            'template' => 'appointment_reminder',
            'status' => ReminderMessageStatus::Failed,
            'occurred_at' => now()->subDays(3),
            'accepted_at' => now()->subDays(3),
            'failed_at' => now()->subDays(3),
        ]);
        $this->actingAs($intruder);

        $patientIds = static function (string $html): array {
            preg_match_all('/patient_id=([^"&]+)/', $html, $matches);

            return array_map(static fn (string $value): int => EncryptedId::decode(rawurldecode($value)), $matches[1]);
        };

        foreach ([['tab' => 'past'], ['tab' => 'past', 'status' => 'not_delivered'], ['tab' => 'upcoming']] as $query) {
            $html = Livewire::withQueryParams($query)->test(Reminders::class)->assertDontSee('Alice Owner')->html();

            expect($patientIds($html))->not->toContain($ownerPatient->id);
        }

        $crossed = Livewire::withQueryParams(['tab' => 'past', 'status' => 'not_delivered'])->test(Reminders::class)
            ->assertSee('Crossed Row');

        expect(collect($crossed->viewData('rows')->items())->firstWhere('patientName', 'Crossed Row')->patientUrl)->toBeNull();
    });

    it('keeps admins and patients out of the Physio Reminders page', function (string $role): void {
        $user = User::factory()->{$role}()->create();
        $this->actingAs($user);

        expect($this->get(Reminders::getUrl(panel: 'physio'))->status())->toBeIn([302, 403]);
        Livewire::withQueryParams([])->test(Reminders::class)->assertForbidden();
    })->with(['admin', 'patient']);
});

<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Carbon\Carbon;
use Livewire\Livewire;

function seedTherapistWhatsAppUsageAuditLog(array $attributes, Carbon $createdAt): AuditLog
{
    $log = AuditLog::query()->create($attributes);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

function seedTherapistWhatsAppUsage(TherapistProfile $profile): Patient
{
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    seedTherapistWhatsAppUsageAuditLog([
        'action' => 'patient.portal_activation_sent',
        'entity_type' => Patient::class,
        'entity_id' => $patient->id,
    ], Carbon::parse('2026-06-10 10:00:00'));

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $profile->user_id,
        'patient_id' => $patient->id,
    ]);

    seedTherapistWhatsAppUsageAuditLog([
        'action' => 'reminder.sent',
        'entity_type' => AppointmentSchedule::class,
        'entity_id' => $appointment->id,
    ], Carbon::parse('2026-06-12 09:00:00'));

    return $patient;
}

describe('TherapistDetails — WhatsApp usage card', function (): void {
    it('renders the WhatsApp usage card with seeded counts for the current month', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        seedTherapistWhatsAppUsage($profile);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->assertSee('WhatsApp usage')
            ->assertSee('Reminder timing')
            ->assertSee('24 hours before')
            ->assertSee('Total sends')
            ->assertSee('Activation links')
            ->assertSee('Appointment reminders')
            ->assertSet('whatsappUsage.total', 2)
            ->assertSet('whatsappUsage.activation', 1)
            ->assertSet('whatsappUsage.reminders', 1)
            ->assertSet('reminderMode', ReminderMode::Relative->value)
            ->assertSet('reminderTimeLabel', '');

        Carbon::setTestNow();
    });

    it('shows fixed daily reminder time when the therapist chose fixed_time', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $therapistUser->id,
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '09:30:00',
        ]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->assertSee('Reminder timing')
            ->assertSee('Fixed daily time')
            ->assertSee('Daily send time')
            ->assertSee('9:30 AM')
            ->assertSet('reminderMode', ReminderMode::FixedTime->value)
            ->assertSet('reminderTimeLabel', '9:30 AM');
    });

    it('updates counts when the period preset changes', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-04 12:00:00'));

        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patient = seedTherapistWhatsAppUsage($profile);

        $extraActivation = AuditLog::query()->create([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ]);
        $extraActivation->forceFill([
            'created_at' => Carbon::parse('2026-06-04 08:00:00'),
            'updated_at' => Carbon::parse('2026-06-04 08:00:00'),
        ])->save();

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('setWhatsAppPeriod', 'daily')
            ->assertSet('whatsappUsage.activation', 1)
            ->assertSet('whatsappUsage.reminders', 0)
            ->assertSet('whatsappUsage.total', 1);

        Carbon::setTestNow();
    });

    it('applies a custom date range when both dates are set and Apply is clicked', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        seedTherapistWhatsAppUsage($profile);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('whatsappDateFrom', '2026-06-10')
            ->set('whatsappDateTo', '2026-06-11')
            ->call('applyWhatsAppDateRange')
            ->assertSet('whatsappUsage.activation', 1)
            ->assertSet('whatsappUsage.reminders', 0)
            ->assertSet('whatsappUsage.total', 1)
            ->assertSet('whatsappUsage.periodLabel', '2026-06-10 to 2026-06-11');
    });

    it('shows an incomplete range notification and does not apply a partial custom range', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        seedTherapistWhatsAppUsage($profile);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('whatsappDateFrom', '2026-06-10')
            ->set('whatsappDateTo', '')
            ->call('applyWhatsAppDateRange')
            ->assertSet('whatsappDateFrom', '')
            ->assertSet('whatsappDateTo', '')
            ->assertSet('whatsappUsage.total', 2)
            ->assertNotified();

        Carbon::setTestNow();
    });
});

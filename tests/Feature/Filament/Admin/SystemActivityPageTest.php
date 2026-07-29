<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Admin\Pages\SystemActivity;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('renders system activity and filters by panel category, action, actor, and entity type', function (): void {
    $admin = User::factory()->admin()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Admin',
        'email' => 'maya.admin@example.test',
    ]);

    $patient = User::factory()->patient()->create([
        'first_name' => 'Omar',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);
    $patientRecord = Patient::factory()->create([
        'user_id' => $patient->id,
    ]);
    $therapistProfile = TherapistProfile::factory()->create();

    $analyticsLog = AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'admin.analytics_exported',
        'entity_type' => 'admin_analytics',
        'entity_id' => 42,
        'old_values' => null,
        'new_values' => ['format' => 'csv'],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $patientLog = AuditLog::query()->create([
        'user_id' => $patient->id,
        'action' => 'patient.case_report_viewed',
        'entity_type' => 'patient',
        'entity_id' => $patientRecord->id,
        'old_values' => ['status' => 'closed'],
        'new_values' => ['viewed' => true],
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'therapist.export_requested',
        'entity_type' => 'therapist_profile',
        'entity_id' => $therapistProfile->id,
        'old_values' => null,
        'new_values' => ['patient_count' => 3],
        'created_at' => now()->subMinutes(2),
        'updated_at' => now()->subMinutes(2),
    ]);

    AuditLog::query()->create([
        'user_id' => null,
        'action' => 'password_recovery.otp_sent',
        'entity_type' => 'users',
        'entity_id' => 10,
        'old_values' => null,
        'new_values' => ['channel' => 'email'],
        'created_at' => now()->subMinutes(3),
        'updated_at' => now()->subMinutes(3),
    ]);

    $this->actingAs($admin)
        ->get(SystemActivity::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('System Activity')
        ->assertSee('Readable business and security events, with technical audit details one click away.');

    $patientUrlPrefix = \Illuminate\Support\Str::before(PatientDetail::getUrl(['patient' => 'probe'], panel: 'admin'), 'probe');
    $therapistUrlPrefix = \Illuminate\Support\Str::before(TherapistDetails::getUrl(['therapist_id' => 'probe'], panel: 'admin'), 'probe');

    Livewire::test(SystemActivity::class)
        ->assertSuccessful()
        ->assertSee('#1')
        ->assertSee('#2')
        ->assertSee('Analytics Exported (1)')
        ->assertSee('Case Report Viewed (1)')
        ->assertSee('Password Recovery Code Sent (1)')
        ->assertSee('Patient (1)')
        ->assertSee('Therapist Profile (1)')
        ->assertSee('Maya Admin (Admin) exported admin analytics as csv.')
        ->assertSee('Omar Patient (Patient) viewed a case report for Patient #'.$patientRecord->id.'.')
        ->assertSee('A password recovery code was sent by email for User #10.')
        ->assertSee('Maya Admin (Admin)')
        ->assertSee('Patient #'.$patientRecord->id)
        ->assertSee('Therapist Profile #'.$therapistProfile->id)
        ->assertSee('View details')
        ->assertSee($patientUrlPrefix, false)
        ->assertSee($therapistUrlPrefix, false)
        ->assertDontSee('Raw action')
        ->assertSee('System')
        ->assertDontSee('Delete')
        ->assertDontSee('Create')
        ->assertDontSee('Edit')
        ->call('viewDetails', $analyticsLog->id, 1)
        ->assertSet('showDetailsModal', true)
        ->assertSee('Technical details')
        ->assertSee('Raw action')
        ->assertSee('admin.analytics_exported')
        ->assertSee('Event #1')
        ->call('closeDetails')
        ->assertSet('showDetailsModal', false)
        ->call('viewDetails', $patientLog->id, 2)
        ->assertSee('Patient #'.$patientRecord->id)
        ->assertSee($patientUrlPrefix, false)
        ->assertSee('Event #2')
        ->call('closeDetails')
        ->assertSet('showDetailsModal', false)
        ->call('selectPanelCategory', 'auth')
        ->assertSee('Password Recovery Code Sent (1)')
        ->assertDontSee('Patient #'.$patientRecord->id)
        ->call('selectPanelCategory', 'all')
        ->call('selectAction', 'patient.case_report_viewed')
        ->assertSee('Case Report Viewed (1)')
        ->assertDontSee('Admin Analytics #42')
        ->call('selectAction', 'all')
        ->call('selectActorId', (string) $admin->id)
        ->assertSee('Analytics Exported (1)')
        ->assertDontSee('Patient #'.$patientRecord->id)
        ->call('selectActorId', 'all')
        ->call('selectEntityType', 'patient')
        ->assertSee('Case Report Viewed (1)')
        ->assertDontSee('Admin Analytics #42');
});

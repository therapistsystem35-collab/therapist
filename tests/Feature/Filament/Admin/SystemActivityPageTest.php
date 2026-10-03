<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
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
        ->assertDontSee('<th scope="col">#</th>', false)
        ->assertSee('Analytics Exported (1)')
        ->assertSee('Case Report Viewed (1)')
        ->assertSee('Password Recovery Code Sent (1)')
        ->assertSee('Patient (1)')
        ->assertSee('Therapist Profile (1)')
        ->assertSee('Maya Admin exported admin analytics as csv.')
        ->assertSee('Maya Admin')
        ->assertSee('Omar Patient')
        ->assertDontSee('Patient #'.$patientRecord->id)
        ->assertDontSee('Therapist Profile #'.$therapistProfile->id)
        ->assertSee('View details')
        ->assertSee('openDetailsById('.$analyticsLog->id.')', false)
        ->assertSee('openDetailsById('.$patientLog->id.')', false)
        ->assertSee('system-activity-rows-payload', false)
        ->assertSee('admin.analytics_exported', false)
        ->assertDontSee('"row_number":', false)
        ->assertSee($patientUrlPrefix, false)
        ->assertSee($therapistUrlPrefix, false)
        ->assertDontSee('wire:click="viewDetails', false)
        ->assertDontSee('Delete')
        ->assertDontSee('Create')
        ->assertDontSee('Edit')
        ->assertSee('TheraLink (automatic)')
        ->call('selectPanelCategory', 'auth')
        ->assertSee('Password Recovery Code Sent (1)')
        ->assertDontSee('viewed a case report for Omar Patient')
        ->call('selectPanelCategory', 'all')
        ->call('selectAction', 'patient.case_report_viewed')
        ->assertSee('Case Report Viewed (1)')
        ->assertDontSee('Maya Admin exported admin analytics')
        ->call('selectAction', 'all')
        ->call('selectActorId', (string) $admin->id)
        ->assertSee('Analytics Exported (1)')
        ->assertDontSee('viewed a case report for Omar Patient')
        ->call('selectActorId', 'all')
        ->call('selectEntityType', 'patient')
        ->assertSee('Case Report Viewed (1)')
        ->assertDontSee('Maya Admin exported admin analytics');
});

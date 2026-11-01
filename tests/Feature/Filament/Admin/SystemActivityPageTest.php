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
    config(['theralink.react_preview' => false]);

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
        ->assertSee('<th scope="col">No.</th>', false)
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
        ->assertSee('x-trap.noscroll="detailsModalOpen"', false)
        ->assertDontSee('x-trap.inert.noscroll="detailsModalOpen"', false)
        ->assertDontSee('document.body.style.overflow = detailsModalOpen', false)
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

    expect(substr_count(Livewire::test(SystemActivity::class)->html(), 'x-trap.noscroll="detailsModalOpen"'))
        ->toBe(1);
});

it('normalizes and persists only supported per-page query values and resets the page when changed', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::withQueryParams(['perPage' => '200'])
        ->test(SystemActivity::class)
        ->assertSet('perPage', 200)
        ->set('activityCursor', 'stale-cursor')
        ->set('activityRowOffset', 200)
        ->set('perPage', 500)
        ->assertSet('perPage', 500)
        ->assertSet('activityCursor', null)
        ->assertSet('activityRowOffset', 0)
        ->assertDispatched('system-activity-scroll-top');

    Livewire::test(SystemActivity::class)
        ->set('perPage', 999)
        ->assertSet('perPage', 100);

    foreach (['99', '201', 'all', '', '-1'] as $invalid) {
        Livewire::withQueryParams(['perPage' => $invalid])
            ->test(SystemActivity::class)
            ->assertSet('perPage', 100);
    }
});

it('numbers rows across pages at every supported page size and renders one custom paginator', function (): void {
    $admin = User::factory()->admin()->create();
    $now = now();
    AuditLog::query()->insert(array_map(static fn (int $index): array => [
        'user_id' => null,
        'action' => 'settings.updated',
        'entity_type' => 'settings',
        'entity_id' => $index,
        'old_values' => null,
        'new_values' => null,
        'ip_address' => null,
        'user_agent' => null,
        'created_at' => $now->copy()->subSeconds($index),
        'updated_at' => $now->copy()->subSeconds($index),
    ], range(1, 501)));
    $this->actingAs($admin);

    foreach (SystemActivity::PER_PAGE_OPTIONS as $perPage) {
        $component = Livewire::withQueryParams(['perPage' => (string) $perPage])->test(SystemActivity::class);
        $component->assertSee('data-row-number="1"', false);

        $html = $component->html();
        expect(substr_count($html, 'aria-label="Activity pagination"'))->toBe(1)
            ->and(substr_count($html, 'Showing '))->toBe(1)
            ->and(substr_count($html, 'aria-label="Next page"'))->toBe(1);

        // Keyset next: pull the encoded cursor from the Next button payload.
        preg_match('/goToNextActivityPage\(([^)]+)\)/', $html, $matches);
        expect($matches[1] ?? null)->not->toBeNull();

        $nextCursor = trim($matches[1], " \t\n\r\0\x0B'\"");
        // @js() wraps a JSON string — decode if needed.
        $decoded = json_decode($nextCursor, true);
        if (is_string($decoded)) {
            $nextCursor = $decoded;
        }

        $component->call('goToNextActivityPage', $nextCursor)
            ->assertSee('data-row-number="'.($perPage + 1).'"', false)
            ->assertSet('activityRowOffset', $perPage)
            ->assertDispatched('system-activity-scroll-top');
    }
});

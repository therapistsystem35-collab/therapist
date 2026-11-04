<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistProfileTab;
use Livewire\Livewire;

it('shows the switch off by default with the helper text', function (): void {
    $profile = TherapistProfile::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    expect($profile->fresh()->can_edit_patient_identity)->toBeFalse();

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('canEditPatientIdentity', false)
        ->assertSee('Can edit patient identity')
        ->assertSee('Lets this therapist edit name, date of birth, gender, nationality and contact details for patients only they follow.')
        ->assertSeeHtml('wire:click="setPatientIdentityPermission(true)"');
});

it('saves the switch on change and audits the boolean only', function (): void {
    $profile = TherapistProfile::factory()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->call('setPatientIdentityPermission', true)
        ->assertSet('canEditPatientIdentity', true)
        ->assertSeeHtml('wire:click="setPatientIdentityPermission(false)"')
        ->call('setPatientIdentityPermission', true)
        ->call('setPatientIdentityPermission', false)
        ->assertSet('canEditPatientIdentity', false);

    $logs = AuditLog::query()
        ->where('action', 'therapist.patient_identity_permission_updated')
        ->orderBy('id')
        ->get();

    // The repeated "true" is a no-op and writes no row.
    expect($profile->fresh()->can_edit_patient_identity)->toBeFalse()
        ->and($logs)->toHaveCount(2)
        ->and($logs[0]->user_id)->toBe($admin->id)
        ->and($logs[0]->old_values)->toBe(['can_edit_patient_identity' => false])
        ->and($logs[0]->new_values)->toBe(['can_edit_patient_identity' => true])
        ->and($logs[1]->new_values)->toBe(['can_edit_patient_identity' => false]);
});

it('presents the switch change in System Activity', function (): void {
    $profile = TherapistProfile::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->call('setPatientIdentityPermission', true);

    $log = AuditLog::query()->where('action', 'therapist.patient_identity_permission_updated')->sole();
    $presented = app(ActivityPresenterRegistry::class)->present(
        $log,
        ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)),
    );

    expect($presented['headline'])->toContain('allowed')->toContain('to edit patient identity')
        ->and($presented['badge_label'])->toBe('Patient Identity Permission Updated');
});

it('refuses the Profile tab, and so the switch, to non-admins', function (): void {
    $profile = TherapistProfile::factory()->create();
    $this->actingAs($profile->user);

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->assertForbidden();

    expect($profile->fresh()->can_edit_patient_identity)->toBeFalse();
});

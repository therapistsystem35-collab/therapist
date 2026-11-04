<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function adminIdentityPatient(): Patient
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'first_name' => 'Sarah',
        'middle_name' => null,
        'last_name' => 'Demo',
        'gender' => 'female',
        'date_of_birth' => '1992-06-15',
        'phone' => '+96171222333',
        'email' => 'sarah.demo@example.com',
        'nationality' => null,
        'blood_type' => null,
        'address' => 'Beirut',
    ]);

    return Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id])->load('user');
}

function adminIdentityEditor(Patient $patient): Testable
{
    test()->actingAs(User::factory()->admin()->create());

    return Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity');
}

it('logs one value-free row per changed field with basis admin', function (): void {
    $patient = adminIdentityPatient();

    adminIdentityEditor($patient)
        ->set('editFirstName', 'Sara')
        ->set('editAddress', 'Saida')
        ->set('editDob', '')
        ->call('saveIdentity')
        ->assertHasNoErrors();

    $user = $patient->user->fresh();
    $rows = AuditLog::query()->where('action', 'patient.identity_field_updated')->orderBy('id')->get();

    expect($user->first_name)->toBe('Sara')
        ->and($user->address)->toBe('Saida')
        ->and($user->date_of_birth)->toBeNull()
        ->and($rows->pluck('new_values.field')->all())->toEqualCanonicalizing(['first_name', 'address', 'date_of_birth'])
        ->and($rows->pluck('new_values.basis')->unique()->all())->toBe(['admin'])
        ->and($rows->pluck('new_values.actor_role')->unique()->all())->toBe(['admin'])
        ->and($rows->pluck('old_values')->filter()->all())->toBe([])
        ->and($rows->toJson())->not->toContain('Saida')->not->toContain('Sara"')->not->toContain('1992')
        ->and(AuditLog::query()->where('action', 'patient.identity_updated')->exists())->toBeFalse();
});

it('writes no audit row when the admin saves without changes', function (): void {
    $patient = adminIdentityPatient();

    adminIdentityEditor($patient)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    expect(AuditLog::query()->whereIn('action', ['patient.identity_field_updated', 'patient.identity_updated'])->exists())
        ->toBeFalse();
});

it('rejects a phone or email owned by another account with a field error and saves nothing', function (string $field): void {
    $patient = adminIdentityPatient();
    User::factory()->patient()->create(['phone' => '+96171444555', 'email' => 'taken@example.com']);

    $editor = adminIdentityEditor($patient)->set('editFirstName', 'Sara');

    $field === 'phone'
        ? $editor->set('editPhone', '+96171444555')->call('saveIdentity')->assertHasErrors(['editPhone'])
        : $editor->set('editEmail', 'TAKEN@example.com')->call('saveIdentity')->assertHasErrors(['editEmail']);

    expect($patient->user->fresh()->first_name)->toBe('Sarah')
        ->and(AuditLog::query()->where('action', 'patient.identity_field_updated')->exists())->toBeFalse();
})->with(['phone', 'email']);

it('shows field and basis in System Activity, never a value', function (): void {
    $patient = adminIdentityPatient();

    adminIdentityEditor($patient)
        ->set('editAddress', 'Saida')
        ->call('saveIdentity');

    $log = AuditLog::query()->where('action', 'patient.identity_field_updated')->sole();
    $presented = app(ActivityPresenterRegistry::class)->present(
        $log,
        ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)),
    );
    $details = json_encode($presented['details']);

    expect($details)->toContain('address')->toContain('admin')
        ->not->toContain('Saida')->not->toContain('Beirut')
        ->and($presented['changes'])->toBe([]);
});

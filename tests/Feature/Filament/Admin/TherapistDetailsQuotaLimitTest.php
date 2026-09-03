<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('adds patient quota via modal and updates therapist profile max_patients', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 100,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSee('Patient quota')
        ->assertSee('Add patients')
        ->set('quotaLimitData.type', 'patients')
        ->set('quotaLimitData.nb', '25')
        ->set('quotaLimitData.note', 'Approved expansion')
        ->call('submitQuotaLimit')
        ->assertHasNoErrors()
        ->assertDispatched('therapist-quota-limits-changed');

    $profile->refresh();

    $record = QuotaLimit::query()->where('therapist_id', $profile->user_id)->first();

    expect($profile->max_patients)->toBe(125)
        ->and($record)->not->toBeNull()
        ->and($record->number)->toBe(25)
        ->and($record->type)->toBe('patients')
        ->and($record->note)->toBe('Approved expansion');
});

it('adds patient quota when values are passed explicitly from the form', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 50,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitQuotaLimit', [
            'type' => 'patients',
            'nb' => '10',
            'note' => 'Manual top-up',
        ])
        ->assertHasNoErrors();

    expect($profile->fresh()->max_patients)->toBe(60);
});

it('rejects invalid patient quota amount', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 100,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('quotaLimitData.type', 'patients')
        ->set('quotaLimitData.nb', '0')
        ->call('submitQuotaLimit')
        ->assertHasErrors(['quotaLimitData.nb']);

    expect($profile->fresh()->max_patients)->toBe(100)
        ->and(QuotaLimit::query()->count())->toBe(0);
});

it('adds storage quota and updates therapist profile max_storage', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_storage' => 1024,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitQuotaLimit', [
            'type' => 'storage',
            'nb' => '2048',
            'note' => 'Extra storage',
        ])
        ->assertHasNoErrors();

    $profile->refresh();

    $record = QuotaLimit::query()->where('therapist_id', $profile->user_id)->first();

    expect($profile->max_storage)->toBe(3072)
        ->and($record->number)->toBe(2048)
        ->and($record->type)->toBe('storage');
});

it('shows plan plus extra patient limit breakdown on therapist details', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 550,
    ]);

    $plan = \App\Domains\Subscriptions\Models\SubscriptionPlan::factory()->create([
        'max_patients' => 500,
        'is_active' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'status' => \App\Domains\Subscriptions\Enums\SubscriptionStatus::Active,
        'plan_json' => [
            'name' => $plan->name,
            'max_patients' => 500,
        ],
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => 'patients',
        'number' => 50,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('patientLimitBreakdown', '500 + 50')
        ->assertSet('extraPatients', 50)
        ->assertSet('planMaxPatients', 500)
        ->assertSee('500 + 50');
});

it('removes patient quota via therapist details when usage still fits', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 125,
    ]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => 'patients',
        'number' => 25,
        'note' => 'Temporary bump',
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('pendingRemoveQuotaLimitId', $record->id)
        ->call('removeQuotaLimit')
        ->assertHasNoErrors()
        ->assertDispatched('therapist-quota-limits-changed');

    expect($profile->fresh()->max_patients)->toBe(100)
        ->and(QuotaLimit::query()->whereKey($record->id)->exists())->toBeFalse();
});

it('rejects removing patient quota via therapist details when patients exceed reduced limit', function (): void {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_patients' => 125,
    ]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => 'patients',
        'number' => 25,
    ]);

    \App\Domains\Patients\Models\Patient::factory()->count(110)->create([
        'therapist_id' => $profile->user_id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('pendingRemoveQuotaLimitId', $record->id)
        ->call('removeQuotaLimit');

    expect($profile->fresh()->max_patients)->toBe(125)
        ->and(QuotaLimit::query()->whereKey($record->id)->exists())->toBeTrue();
});

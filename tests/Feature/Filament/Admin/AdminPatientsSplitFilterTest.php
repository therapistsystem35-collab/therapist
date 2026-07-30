<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Patients;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/**
 * Phase 3 — Admin Patients split Case Status / Account Status filters.
 */
describe('admin patients split filters — repository', function (): void {
    it('filters by case status open/closed/all independently', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $openUser = User::factory()->patient()->create(['is_active' => true]);
        $openPatient = Patient::factory()->create([
            'user_id' => $openUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'active']);

        $closedUser = User::factory()->patient()->create(['is_active' => true]);
        $closedPatient = Patient::factory()->create([
            'user_id' => $closedUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($closedPatient)->create(['status' => 'closed']);

        $onHoldUser = User::factory()->patient()->create(['is_active' => true]);
        $onHoldPatient = Patient::factory()->create([
            'user_id' => $onHoldUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($onHoldPatient)->create(['status' => 'on_hold']);

        $noneUser = User::factory()->patient()->create(['is_active' => true]);
        Patient::factory()->create([
            'user_id' => $noneUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $repo = app(IAdminPatientRepository::class);

        $openIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))
            ->pluck('id')
            ->all();
        $closedIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'closed'))
            ->pluck('id')
            ->all();
        $allIds = $repo->listAllWithFilters(new AdminPatientFilterData())
            ->pluck('id')
            ->all();

        expect($openIds)->toContain($openUser->id)
            ->and($openIds)->not->toContain($closedUser->id)
            ->and($openIds)->not->toContain($onHoldUser->id)
            ->and($openIds)->not->toContain($noneUser->id)
            ->and($closedIds)->toContain($closedUser->id)
            ->and($closedIds)->toContain($onHoldUser->id)
            ->and($closedIds)->toContain($noneUser->id)
            ->and($closedIds)->not->toContain($openUser->id)
            ->and($allIds)->toContain($openUser->id)
            ->and($allIds)->toContain($closedUser->id)
            ->and($allIds)->toContain($onHoldUser->id)
            ->and($allIds)->toContain($noneUser->id);
    });

    it('filters by account status active/disabled/all independently', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $activeUser = User::factory()->patient()->create(['is_active' => true]);
        Patient::factory()->create([
            'user_id' => $activeUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $disabledUser = User::factory()->patient()->create(['is_active' => false]);
        Patient::factory()->create([
            'user_id' => $disabledUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $repo = app(IAdminPatientRepository::class);

        $activeIds = $repo->listAllWithFilters(new AdminPatientFilterData(accountStatusFilter: 'active'))
            ->pluck('id')
            ->all();
        $disabledIds = $repo->listAllWithFilters(new AdminPatientFilterData(accountStatusFilter: 'disabled'))
            ->pluck('id')
            ->all();

        expect($activeIds)->toContain($activeUser->id)
            ->and($activeIds)->not->toContain($disabledUser->id)
            ->and($disabledIds)->toContain($disabledUser->id)
            ->and($disabledIds)->not->toContain($activeUser->id);
    });

    it('ANDs case status and account status together', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $openActive = User::factory()->patient()->create(['is_active' => true]);
        $openActivePatient = Patient::factory()->create([
            'user_id' => $openActive->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openActivePatient)->create(['status' => 'active']);

        $openDisabled = User::factory()->patient()->create(['is_active' => false]);
        $openDisabledPatient = Patient::factory()->create([
            'user_id' => $openDisabled->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openDisabledPatient)->create(['status' => 'active']);

        $closedActive = User::factory()->patient()->create(['is_active' => true]);
        Patient::factory()->create([
            'user_id' => $closedActive->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $ids = app(IAdminPatientRepository::class)
            ->listAllWithFilters(new AdminPatientFilterData(
                caseStatusFilter: 'open',
                accountStatusFilter: 'active',
            ))
            ->pluck('id')
            ->all();

        expect($ids)->toContain($openActive->id)
            ->and($ids)->not->toContain($openDisabled->id)
            ->and($ids)->not->toContain($closedActive->id);
    });

    it('treats a multi-therapist person as Open when any relationship has an active injury', function (): void {
        $sharedUser = User::factory()->patient()->create(['is_active' => true]);

        $therapistA = TherapistProfile::factory()->create();
        $therapistB = TherapistProfile::factory()->create();

        $patientA = Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistA->user_id,
        ]);
        Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistB->user_id,
        ]);

        Injury::factory()->forPatient($patientA)->create(['status' => 'active']);

        $repo = app(IAdminPatientRepository::class);

        $openIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))
            ->pluck('id')
            ->all();
        $closedIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'closed'))
            ->pluck('id')
            ->all();

        // One row (person grain), Open because therapist A has an active case.
        expect($openIds)->toContain($sharedUser->id)
            ->and($closedIds)->not->toContain($sharedUser->id)
            ->and($openIds)->toHaveCount(1);

        $row = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))->first();
        expect((bool) $row->has_open_case)->toBeTrue()
            ->and($row->patients)->toHaveCount(2);
    });

    it('classifies a multi-therapist person as Open when one relationship is closed and another is active', function (): void {
        $sharedUser = User::factory()->patient()->create(['is_active' => true]);

        $therapistA = TherapistProfile::factory()->create();
        $therapistB = TherapistProfile::factory()->create();

        $closedPatient = Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistA->user_id,
        ]);
        $openPatient = Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistB->user_id,
        ]);

        Injury::factory()->forPatient($closedPatient)->create(['status' => 'closed']);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'active']);

        $repo = app(IAdminPatientRepository::class);

        $openIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))
            ->pluck('id')
            ->all();
        $closedIds = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'closed'))
            ->pluck('id')
            ->all();

        // Core design risk: person grain must not flip to Closed because therapist A closed.
        expect($openIds)->toContain($sharedUser->id)
            ->and($closedIds)->not->toContain($sharedUser->id)
            ->and($openIds)->toHaveCount(1)
            ->and($closedIds)->toHaveCount(0);

        $row = $repo->listAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))->first();
        expect((bool) $row->has_open_case)->toBeTrue()
            ->and($row->patients)->toHaveCount(2);

        Cache::flush();
        $stats = app(IAdminPatientService::class)->stats();
        expect($stats['total'])->toBe(1)
            ->and($stats['open'])->toBe(1)
            ->and($stats['closed'])->toBe(0);
    });

    it('stat cards open/closed/active/disabled match unfiltered counts', function (): void {
        Cache::flush();

        $therapist = TherapistProfile::factory()->create();

        $openActive = User::factory()->patient()->create(['is_active' => true]);
        $openActivePatient = Patient::factory()->create([
            'user_id' => $openActive->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openActivePatient)->create(['status' => 'active']);

        $closedDisabled = User::factory()->patient()->create(['is_active' => false]);
        Patient::factory()->create([
            'user_id' => $closedDisabled->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $stats = app(IAdminPatientService::class)->stats();
        $repo = app(IAdminPatientRepository::class);

        expect($stats['total'])->toBe(2)
            ->and($stats['active'])->toBe(1)
            ->and($stats['disabled'])->toBe(1)
            ->and($stats['open'])->toBe(1)
            ->and($stats['closed'])->toBe(1)
            ->and($stats['open'])->toBe(
                $repo->countAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'open'))
            )
            ->and($stats['closed'])->toBe(
                $repo->countAllWithFilters(new AdminPatientFilterData(caseStatusFilter: 'closed'))
            )
            ->and($stats['active'])->toBe(
                $repo->countAllWithFilters(new AdminPatientFilterData(accountStatusFilter: 'active'))
            )
            ->and($stats['disabled'])->toBe(
                $repo->countAllWithFilters(new AdminPatientFilterData(accountStatusFilter: 'disabled'))
            );
    });

    it('busts admin patient stats cache when InjuryService closes a case', function (): void {
        Cache::flush();

        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);

        $user = User::factory()->patient()->create(['is_active' => true]);
        $patient = Patient::factory()->create([
            'user_id' => $user->id,
            'therapist_id' => $therapistUser->id,
        ]);
        $injury = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        $service = app(IAdminPatientService::class);
        expect($service->stats()['open'])->toBe(1)
            ->and(Cache::has(AdminPatientService::STATS_CACHE_KEY))->toBeTrue();

        $this->actingAs($therapistUser);
        app(\App\Domains\Injuries\Interface\Services\IInjuryService::class)->closeCase($injury);

        expect(Cache::has(AdminPatientService::STATS_CACHE_KEY))->toBeFalse()
            ->and($service->stats()['open'])->toBe(0)
            ->and($service->stats()['closed'])->toBe(1);
    });
});

describe('admin patients split filters — Livewire page', function (): void {
    it('applies case and account filters independently and combined', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = TherapistProfile::factory()->create();

        $openActive = User::factory()->patient()->create([
            'first_name' => 'SplitOpen',
            'last_name' => 'Active',
            'is_active' => true,
        ]);
        $openActivePatient = Patient::factory()->create([
            'user_id' => $openActive->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openActivePatient)->create(['status' => 'active']);

        $openDisabled = User::factory()->patient()->create([
            'first_name' => 'SplitOpen',
            'last_name' => 'Disabled',
            'is_active' => false,
        ]);
        $openDisabledPatient = Patient::factory()->create([
            'user_id' => $openDisabled->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openDisabledPatient)->create(['status' => 'active']);

        $closedActive = User::factory()->patient()->create([
            'first_name' => 'SplitClosed',
            'last_name' => 'Active',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $closedActive->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $this->actingAs($admin);

        $caseOnly = Livewire::test(Patients::class)
            ->set('draftCaseStatusFilter', 'open')
            ->set('draftAccountStatusFilter', 'all')
            ->call('applyFilters');

        $caseIds = collect($caseOnly->viewData('patients')->items())->pluck('id')->all();
        expect($caseIds)->toContain($openActive->id)
            ->and($caseIds)->toContain($openDisabled->id)
            ->and($caseIds)->not->toContain($closedActive->id)
            ->and($caseOnly->viewData('patients')->total())->toBe(2)
            ->and($caseOnly->viewData('stats')['open'])->toBe(2)
            ->and($caseOnly->viewData('stats')['closed'])->toBe(1);

        $accountOnly = Livewire::test(Patients::class)
            ->set('draftCaseStatusFilter', 'all')
            ->set('draftAccountStatusFilter', 'disabled')
            ->call('applyFilters');

        $accountIds = collect($accountOnly->viewData('patients')->items())->pluck('id')->all();
        expect($accountIds)->toBe([$openDisabled->id])
            ->and($accountOnly->viewData('patients')->total())->toBe(1);

        $combined = Livewire::test(Patients::class)
            ->set('draftCaseStatusFilter', 'open')
            ->set('draftAccountStatusFilter', 'active')
            ->call('applyFilters');

        expect(collect($combined->viewData('patients')->items())->pluck('id')->all())
            ->toBe([$openActive->id])
            ->and($combined->viewData('patients')->total())->toBe(1);
    });

    it('shows dual Open/Closed and Active/Disabled badges for a multi-therapist person', function (): void {
        $admin = User::factory()->admin()->create();
        $sharedUser = User::factory()->patient()->create([
            'first_name' => 'MultiTher',
            'last_name' => 'Person',
            'is_active' => true,
        ]);

        $therapistA = TherapistProfile::factory()->create();
        $therapistB = TherapistProfile::factory()->create();

        $patientA = Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistA->user_id,
        ]);
        Patient::factory()->create([
            'user_id' => $sharedUser->id,
            'therapist_id' => $therapistB->user_id,
        ]);
        Injury::factory()->forPatient($patientA)->create(['status' => 'active']);

        $this->actingAs($admin);

        $component = Livewire::test(Patients::class)
            ->set('draftSearch', 'MultiTher')
            ->call('applyFilters');

        $row = collect($component->viewData('patients')->items())->first();

        expect($row)->not->toBeNull()
            ->and((bool) $row->has_open_case)->toBeTrue()
            ->and((bool) $row->is_active)->toBeTrue()
            ->and($row->patients)->toHaveCount(2);

        $component->assertSee('Open')
            ->assertSee('Active');
    });

    it('applies case and account status from DOM overrides when server draft is stale', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = TherapistProfile::factory()->create();

        $openUser = User::factory()->patient()->create(['is_active' => true]);
        $openPatient = Patient::factory()->create([
            'user_id' => $openUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'active']);

        $closedUser = User::factory()->patient()->create(['is_active' => true]);
        Patient::factory()->create([
            'user_id' => $closedUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $disabledUser = User::factory()->patient()->create(['is_active' => false]);
        Patient::factory()->create([
            'user_id' => $disabledUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $this->actingAs($admin);

        // Stale server draft still "open"; DOM override (Apply flush) sends "closed".
        $closedApply = Livewire::test(Patients::class)
            ->set('draftCaseStatusFilter', 'open')
            ->set('draftAccountStatusFilter', 'all')
            ->call('applyFilters', null, null, 'closed', 'all');

        expect($closedApply->get('caseStatusFilter'))->toBe('closed')
            ->and($closedApply->get('draftCaseStatusFilter'))->toBe('closed')
            ->and(collect($closedApply->viewData('patients')->items())->pluck('id')->all())
            ->toContain($closedUser->id)
            ->not->toContain($openUser->id)
            ->and($closedApply->viewData('patients')->total())->toBe(2);

        // Stale server draft still "active"; DOM override sends "disabled".
        $disabledApply = Livewire::test(Patients::class)
            ->set('draftCaseStatusFilter', 'all')
            ->set('draftAccountStatusFilter', 'active')
            ->call('applyFilters', null, null, 'all', 'disabled');

        expect($disabledApply->get('accountStatusFilter'))->toBe('disabled')
            ->and($disabledApply->get('draftAccountStatusFilter'))->toBe('disabled')
            ->and(collect($disabledApply->viewData('patients')->items())->pluck('id')->all())
            ->toBe([$disabledUser->id]);
    });
});

<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

describe('physio patients split filters — repository', function (): void {
    it('filters by case status open/closed/all with active + on_hold as open', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $activePatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($activePatient)->create(['status' => 'active']);

        $onHoldPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($onHoldPatient)->create(['status' => 'on_hold']);

        $closedPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($closedPatient)->create(['status' => 'closed']);

        $zeroCasePatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

        $repo = app(PhysioPatientListRepository::class);

        $openIds = $repo->listForTherapist(
            (int) $therapist->user_id,
            new PhysioPatientListFilterData(caseStatusFilter: 'open'),
        )->getCollection()->pluck('id')->all();

        $closedIds = $repo->listForTherapist(
            (int) $therapist->user_id,
            new PhysioPatientListFilterData(caseStatusFilter: 'closed'),
        )->getCollection()->pluck('id')->all();

        $allIds = $repo->listForTherapist((int) $therapist->user_id)
            ->getCollection()->pluck('id')->all();

        expect($openIds)->toContain($activePatient->id)
            ->and($openIds)->toContain($onHoldPatient->id)
            ->and($openIds)->not->toContain($closedPatient->id)
            ->and($openIds)->not->toContain($zeroCasePatient->id)
            ->and($closedIds)->toContain($closedPatient->id)
            ->and($closedIds)->toContain($zeroCasePatient->id)
            ->and($closedIds)->not->toContain($activePatient->id)
            ->and($closedIds)->not->toContain($onHoldPatient->id)
            ->and($allIds)->toHaveCount(4);
    });

    it('filters by portal status active/not activated/all independently', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $activeUser = User::factory()->patient()->create([
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);
        $activePatient = Patient::factory()->create([
            'user_id' => $activeUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $notActivatedUser = User::factory()->patient()->create(['is_active' => false]);
        $notActivatedPatient = Patient::factory()->create([
            'user_id' => $notActivatedUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $repo = app(PhysioPatientListRepository::class);

        $activeIds = $repo->listForTherapist(
            (int) $therapist->user_id,
            new PhysioPatientListFilterData(accountStatusFilter: 'active'),
        )->getCollection()->pluck('id')->all();

        $notActivatedIds = $repo->listForTherapist(
            (int) $therapist->user_id,
            new PhysioPatientListFilterData(accountStatusFilter: 'not_activated'),
        )->getCollection()->pluck('id')->all();

        expect($activeIds)->toContain($activePatient->id)
            ->and($activeIds)->toHaveCount(1)
            ->and($notActivatedIds)->toBe([$notActivatedPatient->id])
            ->and($notActivatedIds)->not->toContain($activePatient->id);
    });

    it('ANDs case status and portal status together', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $openActive = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $openActive->user->update([
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);
        Injury::factory()->forPatient($openActive)->create(['status' => 'active']);

        $openNotActivated = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $openNotActivated->user->update(['is_active' => false]);
        Injury::factory()->forPatient($openNotActivated)->create(['status' => 'active']);

        $closedActive = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $closedActive->user->update([
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $ids = app(PhysioPatientListRepository::class)
            ->listForTherapist(
                (int) $therapist->user_id,
                new PhysioPatientListFilterData(
                    caseStatusFilter: 'open',
                    accountStatusFilter: 'active',
                ),
            )
            ->getCollection()
            ->pluck('id')
            ->all();

        expect($ids)->toContain($openActive->id)
            ->and($ids)->not->toContain($openNotActivated->id)
            ->and($ids)->not->toContain($closedActive->id);
    });

    it('does not leak another therapist open case into this therapist open filter', function (): void {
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

        $repo = app(PhysioPatientListRepository::class);

        expect($repo->listForTherapist(
            (int) $therapistA->user_id,
            new PhysioPatientListFilterData(caseStatusFilter: 'open'),
        )->getCollection()->pluck('id')->all())->toContain($patientA->id)
            ->and($repo->listForTherapist(
                (int) $therapistB->user_id,
                new PhysioPatientListFilterData(caseStatusFilter: 'open'),
            )->getCollection()->pluck('id')->all())->toBe([]);
    });

    it('open and closed stat counts match unfiltered repository predicates', function (): void {
        Cache::flush();

        $therapist = TherapistProfile::factory()->create();

        $openPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'on_hold']);

        Patient::factory()->create(['therapist_id' => $therapist->user_id]);

        $service = app(PhysioPatientListService::class);
        $repo = app(PhysioPatientListRepository::class);

        expect($service->countOpenCasesForTherapist((int) $therapist->user_id))->toBe(1)
            ->and($service->countClosedCasesForTherapist((int) $therapist->user_id))->toBe(1)
            ->and($repo->countForTherapist(
                (int) $therapist->user_id,
                new PhysioPatientListFilterData(caseStatusFilter: 'open'),
            ))->toBe(1)
            ->and($repo->countForTherapist(
                (int) $therapist->user_id,
                new PhysioPatientListFilterData(caseStatusFilter: 'closed'),
            ))->toBe(1);
    });
});

describe('physio patients split filters — Livewire page', function (): void {
    it('applies case and portal filters via applyFilters with DOM overrides', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $openActive = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $openActive->user->update([
            'first_name' => 'Open',
            'last_name' => 'Active',
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);
        Injury::factory()->forPatient($openActive)->create(['status' => 'active']);

        $openNotActivated = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $openNotActivated->user->update([
            'first_name' => 'Open',
            'last_name' => 'NotActivated',
            'is_active' => false,
        ]);
        Injury::factory()->forPatient($openNotActivated)->create(['status' => 'active']);

        $closedActive = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $closedActive->user->update([
            'first_name' => 'Closed',
            'last_name' => 'Active',
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $this->actingAs($user);

        $caseOnly = Livewire::test(PatientsList::class)
            ->call('applyFilters', null, 'open', 'all');

        expect($caseOnly->get('totalCount'))->toBe(2)
            ->and(collect($caseOnly->get('patients')->items())->pluck('id')->all())
            ->toContain($openActive->id, $openNotActivated->id);

        $combined = Livewire::test(PatientsList::class)
            ->call('applyFilters', null, 'open', 'active');

        expect($combined->get('totalCount'))->toBe(1)
            ->and(collect($combined->get('patients')->items())->pluck('id')->all())
            ->toBe([$openActive->id]);
    });

    it('includes on_hold-only patients when case filter is open', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $onHold = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($onHold)->create(['status' => 'on_hold']);

        $closed = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($closed)->create(['status' => 'closed']);

        $this->actingAs($user);

        $open = Livewire::test(PatientsList::class)
            ->call('applyFilters', null, 'open', 'all');

        expect(collect($open->get('patients')->items())->pluck('id')->all())
            ->toContain($onHold->id)
            ->not->toContain($closed->id);
    });

    it('clears both filter dimensions and resets cursor', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        $component = Livewire::test(PatientsList::class)
            ->call('applyFilters', 'Filtered', 'closed', 'not_activated')
            ->assertSet('search', 'Filtered')
            ->assertSet('caseStatusFilter', 'closed')
            ->assertSet('accountStatusFilter', 'not_activated');

        $encoded = $component->get('patients')->nextCursor()?->encode();
        if ($encoded !== null) {
            $component->call('nextPage', $encoded)->assertSet('currentPage', 2);
        }

        $component->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('caseStatusFilter', 'all')
            ->assertSet('accountStatusFilter', 'all')
            ->assertSet('cursor', null)
            ->assertSet('currentPage', 1);
    });

    it('round-trips URL query params case and account into filter props', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $match = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $match->user->update([
            'first_name' => 'UrlRound',
            'last_name' => 'Trip',
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);
        Injury::factory()->forPatient($match)->create(['status' => 'active']);

        Patient::factory()->create(['therapist_id' => $therapist->user_id]);

        $this->actingAs($user);

        $component = Livewire::withQueryParams([
            'q' => 'UrlRound',
            'case' => 'open',
            'account' => 'active',
        ])->test(PatientsList::class);

        expect($component->get('search'))->toBe('UrlRound')
            ->and($component->get('caseStatusFilter'))->toBe('open')
            ->and($component->get('accountStatusFilter'))->toBe('active')
            ->and($component->get('totalCount'))->toBe(1)
            ->and($component->get('caseloadCount'))->toBe(2);
    });

    it('resets cursor when applied caseStatusFilter changes outside applyFilters', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        Patient::factory()->count(25)->create(['therapist_id' => $therapist->user_id]);

        $this->actingAs($user);

        $component = Livewire::test(PatientsList::class);
        $encoded = $component->get('patients')->nextCursor()->encode();
        $component->call('nextPage', $encoded)->assertSet('currentPage', 2);

        $component->set('caseStatusFilter', 'closed')
            ->assertSet('cursor', null)
            ->assertSet('currentPage', 1);
    });

    it('applies portal status from DOM overrides when server drafts are stale', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $activePatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $activePatient->user->update([
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);
        Injury::factory()->forPatient($activePatient)->create(['status' => 'active']);

        $notActivatedPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        $notActivatedPatient->user->update(['is_active' => false]);
        Injury::factory()->forPatient($notActivatedPatient)->create(['status' => 'active']);

        $this->actingAs($user);

        $component = Livewire::test(PatientsList::class)
            ->assertSet('draftAccountStatusFilter', 'all')
            ->assertSet('accountStatusFilter', 'all')
            ->call('applyFilters', '', 'all', 'not_activated');

        expect($component->get('accountStatusFilter'))->toBe('not_activated')
            ->and($component->get('totalCount'))->toBe(1)
            ->and(collect($component->get('patients')->items())->pluck('id')->all())
            ->toBe([$notActivatedPatient->id]);
    });
});

describe('physio patients row badges — has_open_case hydration', function (): void {
    it('hydrates has_open_case on list rows when patient has an active injury', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $openPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'active']);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'closed']);

        $row = app(PhysioPatientListRepository::class)
            ->listForTherapist((int) $therapist->user_id)
            ->getCollection()
            ->firstWhere('id', $openPatient->id);

        expect($row)->not->toBeNull()
            ->and(array_key_exists('has_open_case', $row->getAttributes()))->toBeTrue()
            ->and((bool) $row->has_open_case)->toBeTrue()
            ->and($row->id)->toBe($openPatient->id)
            ->and($row->id)->not->toBe($openPatient->user_id);
    });

    it('hydrates has_open_case as false when patient has only closed injuries or zero cases', function (): void {
        $therapist = TherapistProfile::factory()->create();

        $closedOnly = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
        Injury::factory()->forPatient($closedOnly)->create(['status' => 'closed']);

        $zeroCases = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

        $repo = app(PhysioPatientListRepository::class);
        $rows = $repo->listForTherapist((int) $therapist->user_id)->getCollection();

        $closedRow = $rows->firstWhere('id', $closedOnly->id);
        $zeroRow = $rows->firstWhere('id', $zeroCases->id);

        expect((bool) $closedRow->has_open_case)->toBeFalse()
            ->and((bool) $zeroRow->has_open_case)->toBeFalse();
    });

    it('renders Open case badge text when has_open_case is true', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $openUser = User::factory()->patient()->create([
            'first_name' => 'OpenBadge',
            'middle_name' => null,
            'last_name' => 'RowTest',
        ]);
        $openPatient = Patient::factory()->create([
            'user_id' => $openUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($openPatient)->create(['status' => 'active']);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->assertSet('totalCount', 1)
            ->assertSee('OpenBadge RowTest')
            ->assertSee('Case')
            ->assertSee('Portal')
            ->assertSeeHtml('physio-patients-status-badge--case-open');
    });

    it('renders Closed case badge text when has_open_case is false', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $closedUser = User::factory()->patient()->create([
            'first_name' => 'ClosedBadge',
            'middle_name' => null,
            'last_name' => 'RowTest',
        ]);
        $closedPatient = Patient::factory()->create([
            'user_id' => $closedUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($closedPatient)->create(['status' => 'closed']);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->assertSet('totalCount', 1)
            ->assertSee('ClosedBadge RowTest')
            ->assertSeeHtml('physio-patients-status-badge--case-closed');
    });

    it('renders Not activated and never Disabled for an unclaimed patient row', function (): void {
        $user = User::factory()->therapist()->create();
        $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $portalUser = User::factory()->patient()->create([
            'first_name' => 'Portal',
            'middle_name' => null,
            'last_name' => 'Pending',
            'is_active' => false,
        ]);
        $patient = Patient::factory()->create([
            'user_id' => $portalUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->assertSee('Portal Pending')
            ->assertSee('Not activated')
            ->assertDontSee('Disabled');
    });
});

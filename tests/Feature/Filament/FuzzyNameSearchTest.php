<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Patients as AdminPatientsPage;
use App\Filament\Admin\Pages\Therapist\Therapists as AdminTherapistsPage;
use App\Filament\Physio\Pages\PatientsList;
use Livewire\Livewire;

describe('Task 13 fuzzy name search — Admin Patients', function (): void {
    it('matches hussein via exact, husein/hussain via trigram, hsen via phonetic, and rejects unrelated names', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Assigned',
            'last_name' => 'Therapist',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $targetUser = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Khoury',
            'email' => 'hussein.khoury@example.com',
        ]);
        Patient::factory()->create([
            'user_id' => $targetUser->id,
            'therapist_id' => $therapistUser->id,
            'is_active' => true,
        ]);

        $otherUser = User::factory()->patient()->create([
            'first_name' => 'Marianne',
            'last_name' => 'Bell',
            'email' => 'marianne.bell@example.com',
        ]);
        Patient::factory()->create([
            'user_id' => $otherUser->id,
            'therapist_id' => $therapistUser->id,
            'is_active' => true,
        ]);

        expect($targetUser->fresh()->name_metaphone)->not->toBeNull();

        $this->actingAs($admin);

        foreach (['hussein', 'husein', 'hussain', 'hsen'] as $term) {
            $component = Livewire::test(AdminPatientsPage::class)
                ->set('search', $term);

            $ids = $component->viewData('patients')->getCollection()->pluck('id')->all();

            expect($ids)->toContain($targetUser->id)
                ->and($ids)->not->toContain($otherUser->id);
        }

        $component = Livewire::test(AdminPatientsPage::class)
            ->set('search', 'zzzznotaname');

        expect($component->viewData('patients')->total())->toBe(0);
    });

    it('keeps therapistSearch and accountStatusFilter AND logic with fuzzy patient search', function (): void {
        $admin = User::factory()->admin()->create();

        $matchingTherapist = User::factory()->therapist()->create([
            'first_name' => 'Nour',
            'last_name' => 'Haddad',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $matchingTherapist->id]);

        $otherTherapist = User::factory()->therapist()->create([
            'first_name' => 'Samir',
            'last_name' => 'Farah',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapist->id]);

        $activeMatch = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Active',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $activeMatch->id,
            'therapist_id' => $matchingTherapist->id,
            'is_active' => true,
        ]);

        $disabledMatch = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Disabled',
            'is_active' => false,
        ]);
        Patient::factory()->create([
            'user_id' => $disabledMatch->id,
            'therapist_id' => $matchingTherapist->id,
            'is_active' => false,
        ]);

        $wrongTherapist = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Elsewhere',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $wrongTherapist->id,
            'therapist_id' => $otherTherapist->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientsPage::class)
            ->set('search', 'husein')
            ->set('therapistSearch', 'Nour')
            ->set('accountStatusFilter', 'active');

        $ids = $component->viewData('patients')->getCollection()->pluck('id')->all();

        expect($ids)->toContain($activeMatch->id)
            ->and($ids)->not->toContain($disabledMatch->id)
            ->and($ids)->not->toContain($wrongTherapist->id);
    });
});

describe('Task 13 fuzzy name search — Admin Therapists', function (): void {
    it('matches hussein via exact, husein/hussain via trigram, hsen via phonetic, and rejects unrelated names', function (): void {
        $admin = User::factory()->admin()->create();

        $targetUser = User::factory()->therapist()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Khoury',
            'email' => 'therapist.hussein@example.com',
        ]);
        $targetProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $targetUser->id]);

        $otherUser = User::factory()->therapist()->create([
            'first_name' => 'Marianne',
            'last_name' => 'Bell',
            'email' => 'therapist.marianne@example.com',
        ]);
        $otherProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherUser->id]);

        $this->actingAs($admin);

        foreach (['hussein', 'husein', 'hussain', 'hsen'] as $term) {
            $component = Livewire::test(AdminTherapistsPage::class)
                ->set('search', $term);

            $ids = $component->get('therapists')->getCollection()->pluck('id')->all();

            expect($ids)->toContain($targetProfile->id)
                ->and($ids)->not->toContain($otherProfile->id);
        }

        $component = Livewire::test(AdminTherapistsPage::class)
            ->set('search', 'zzzznotaname');

        expect($component->get('therapists')->total())->toBe(0);
    });

    it('combines fuzzy search with status filter (case-insensitive name match)', function (): void {
        $admin = User::factory()->admin()->create();

        $activeUser = User::factory()->therapist()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Active',
            'is_active' => true,
        ]);
        $activeProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $activeUser->id]);

        $suspendedUser = User::factory()->therapist()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Suspended',
            'is_active' => false,
        ]);
        $suspendedProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $suspendedUser->id]);

        $this->actingAs($admin);

        $ids = Livewire::test(AdminTherapistsPage::class)
            ->set('search', 'HUSEIN')
            ->set('status', 'active')
            ->get('therapists')
            ->getCollection()
            ->pluck('id')
            ->all();

        expect($ids)->toContain($activeProfile->id)
            ->and($ids)->not->toContain($suspendedProfile->id);

        $repoIds = collect(
            app(ITherapistRepository::class)->filterTherapists(
                new FilterTherapistsDTO(search: 'Husein', status: 'suspended', planId: null),
            )->items(),
        )->pluck('id')->all();

        expect($repoIds)->toContain($suspendedProfile->id)
            ->and($repoIds)->not->toContain($activeProfile->id);
    });
});

describe('Task 13 fuzzy name search — Physio Patients list', function (): void {
    it('matches hussein via exact, husein/hussain via trigram, hsen via phonetic, and rejects unrelated names', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $targetUser = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Khoury',
        ]);
        $targetPatient = Patient::factory()->create([
            'user_id' => $targetUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        $otherUser = User::factory()->patient()->create([
            'first_name' => 'Marianne',
            'last_name' => 'Bell',
        ]);
        $otherPatient = Patient::factory()->create([
            'user_id' => $otherUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        $this->actingAs($therapistUser);

        foreach (['hussein', 'husein', 'hussain', 'hsen'] as $term) {
            $component = Livewire::test(PatientsList::class)
                ->set('search', $term);

            $ids = $component->get('patients')->getCollection()->pluck('id')->all();

            expect($ids)->toContain($targetPatient->id)
                ->and($ids)->not->toContain($otherPatient->id);
        }

        $component = Livewire::test(PatientsList::class)
            ->set('search', 'zzzznotaname');

        expect($component->get('patients')->count())->toBe(0);
    });

    it('keeps caseStatusFilter AND logic with fuzzy name search', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $activeUser = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Active',
        ]);
        $activePatient = Patient::factory()->create([
            'user_id' => $activeUser->id,
            'therapist_id' => $therapistUser->id,
        ]);
        \App\Domains\Injuries\Models\Injury::factory()->forPatient($activePatient)->create(['status' => 'active']);

        $inactiveUser = User::factory()->patient()->create([
            'first_name' => 'Hussein',
            'last_name' => 'Inactive',
        ]);
        $inactivePatient = Patient::factory()->create([
            'user_id' => $inactiveUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        $this->actingAs($therapistUser);

        $ids = Livewire::test(PatientsList::class)
            ->set('search', 'husein')
            ->set('caseStatusFilter', 'open')
            ->get('patients')
            ->getCollection()
            ->pluck('id')
            ->all();

        expect($ids)->toContain($activePatient->id)
            ->and($ids)->not->toContain($inactivePatient->id);
    });
});

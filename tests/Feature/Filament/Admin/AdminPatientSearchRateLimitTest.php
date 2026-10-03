<?php

declare(strict_types=1);

use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminPatientModal;
use App\Filament\Admin\Pages\Patients;
use Filament\Notifications\Notification;
use Livewire\Livewire;

describe('admin patients list filter search — rate limiting', function (): void {
    it('blocks applyFilters after the per-minute limit and notifies the admin', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AdminPatientSearchRateLimiter::clear((int) $admin->id);

        $component = Livewire::test(Patients::class);
        $maxAttempts = AdminPatientSearchRateLimiter::maxAttempts();

        for ($i = 0; $i < $maxAttempts; $i++) {
            $component
                ->set('draftSearch', "FilterTerm{$i}")
                ->call('applyFilters')
                ->assertHasNoErrors();
        }

        $component
            ->set('draftSearch', 'FilterTermBlocked')
            ->call('applyFilters')
            ->assertNotified(
                Notification::make()
                    ->title('Too many searches')
                    ->body('Please wait a moment before searching again.')
                    ->warning()
                    ->duration(5000),
            );
    });

    it('allows normal list filter usage well under the per-minute limit', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AdminPatientSearchRateLimiter::clear((int) $admin->id);

        $component = Livewire::test(Patients::class);
        $underLimit = max(1, AdminPatientSearchRateLimiter::maxAttempts() - 1);

        foreach (range(1, min(5, $underLimit)) as $i) {
            $component
                ->set('draftSearch', "NormalUsage{$i}")
                ->call('applyFilters')
                ->assertHasNoErrors()
                ->assertSet('search', "NormalUsage{$i}");
        }
    });
});

describe('admin add patient modal search — rate limiting', function (): void {
    it('blocks searchPatient after the per-minute limit and notifies the admin', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AdminPatientSearchRateLimiter::clear((int) $admin->id);

        $component = Livewire::test(AdminPatientModal::class)->call('resetAddModal');
        $maxAttempts = AdminPatientSearchRateLimiter::maxAttempts();

        for ($i = 0; $i < $maxAttempts; $i++) {
            $component
                ->set('addForm_firstName', 'Rate')
                ->set('addForm_lastName', "Limit{$i}")
                ->set('addForm_isClinicPatient', true)
                ->call('searchPatient')
                ->assertHasNoErrors();
        }

        $component
            ->set('addForm_firstName', 'Rate')
            ->set('addForm_lastName', 'Blocked')
            ->call('searchPatient')
            ->assertNotified(
                Notification::make()
                    ->title('Too many searches')
                    ->body('Please wait a moment before searching again.')
                    ->warning()
                    ->duration(5000),
            );
    });

    it('allows normal add-modal search usage well under the per-minute limit', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AdminPatientSearchRateLimiter::clear((int) $admin->id);

        $component = Livewire::test(AdminPatientModal::class)->call('resetAddModal');
        $underLimit = max(1, AdminPatientSearchRateLimiter::maxAttempts() - 1);

        foreach (range(1, min(5, $underLimit)) as $i) {
            $component
                ->set('addForm_firstName', 'Normal')
                ->set('addForm_lastName', "Search{$i}")
                ->set('addForm_isClinicPatient', true)
                ->call('searchPatient')
                ->assertHasNoErrors()
                ->assertSet('searchState', 'notfound');
        }
    });

    it('shares the same per-minute bucket between list filters and add-modal search', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AdminPatientSearchRateLimiter::clear((int) $admin->id);

        $list = Livewire::test(Patients::class);
        $maxAttempts = AdminPatientSearchRateLimiter::maxAttempts();
        $listHits = intdiv($maxAttempts, 2);
        $modalHits = $maxAttempts - $listHits;

        for ($i = 0; $i < $listHits; $i++) {
            $list
                ->set('draftSearch', "SharedList{$i}")
                ->call('applyFilters')
                ->assertHasNoErrors();
        }

        $modal = Livewire::test(AdminPatientModal::class);

        for ($i = 0; $i < $modalHits; $i++) {
            $modal
                ->call('resetAddModal')
                ->set('addForm_firstName', 'Shared')
                ->set('addForm_lastName', "Modal{$i}")
                ->set('addForm_isClinicPatient', true)
                ->call('searchPatient')
                ->assertHasNoErrors();
        }

        $list
            ->set('draftSearch', 'SharedBlocked')
            ->call('applyFilters')
            ->assertNotified(
                Notification::make()
                    ->title('Too many searches')
                    ->body('Please wait a moment before searching again.')
                    ->warning()
                    ->duration(5000),
            );
    });
});

afterEach(function (): void {
    $userId = auth()->id();

    if ($userId !== null) {
        AdminPatientSearchRateLimiter::clear((int) $userId);
    }
});

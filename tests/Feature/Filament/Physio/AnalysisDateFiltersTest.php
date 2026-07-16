<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Livewire\Livewire;

it('rejects an incomplete custom date range on physio analysis and clears lying inputs', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->set('dateFrom', '2026-02-01')
        ->set('dateTo', '')
        ->call('applyFilters')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertNotified();
});

it('applies a complete custom date range on physio analysis', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->set('dateFrom', '2026-02-01')
        ->set('dateTo', '2026-02-28')
        ->call('applyFilters')
        ->assertSet('dateFrom', '2026-02-01')
        ->assertSet('dateTo', '2026-02-28');
});

it('clears custom dates when physio analysis period pill changes', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->set('dateFrom', '2026-02-01')
        ->set('dateTo', '2026-02-28')
        ->call('applyFilters')
        ->call('setPeriod', 'weekly')
        ->assertSet('period', 'weekly')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '');
});

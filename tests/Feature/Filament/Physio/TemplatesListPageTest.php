<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use Livewire\Livewire;

it('renders the physio templates list with a wired search control', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    Livewire::test(TemplatesList::class)
        ->assertSuccessful()
        ->assertSee('Search templates')
        ->assertSee('x-model="search"', false)
        ->assertSee('Patient intake')
        ->assertSee('Pain assessment (VAS)')
        ->assertSee('Discharge summary');
});

it('returns physio templates over HTTP', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $this->actingAs($user)
        ->get('/physio-dashboard/templates')
        ->assertOk()
        ->assertSee('Templates', false)
        ->assertSee('Create template', false);
});

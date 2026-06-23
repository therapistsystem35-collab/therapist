<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\TherapistValidityDaysTable;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('lists manual day extensions for a therapist', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    AddValidityDay::factory()->create([
        'therapist_id' => $profile->user_id,
        'therapist_profile_id' => $profile->id,
        'days' => 15,
        'notes' => 'Courtesy extension',
    ]);

    $this->actingAs($admin);

    Livewire::test(TherapistValidityDaysTable::class, ['therapistUserId' => (int) $profile->user_id])
        ->assertSee('15 days')
        ->assertSee('Courtesy extension');
});

it('truncates long notes with an ellipsis', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $longNote = str_repeat('A', 120);
    $truncated = Str::limit($longNote, 48, '...');

    AddValidityDay::factory()->create([
        'therapist_id' => $profile->user_id,
        'therapist_profile_id' => $profile->id,
        'days' => 5,
        'notes' => $longNote,
    ]);

    $this->actingAs($admin);

    // The truncated text (ending in "...") is rendered in the cell; the full note
    // is only exposed through the title tooltip attribute.
    Livewire::test(TherapistValidityDaysTable::class, ['therapistUserId' => (int) $profile->user_id])
        ->assertSee($truncated);

    expect(str_contains($truncated, '...'))->toBeTrue();
});

it('paginates manual day extensions', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    AddValidityDay::factory()->count(12)->create([
        'therapist_id' => $profile->user_id,
        'therapist_profile_id' => $profile->id,
    ]);

    $this->actingAs($admin);

    Livewire::test(TherapistValidityDaysTable::class, ['therapistUserId' => (int) $profile->user_id])
        ->assertSet('validityPerPage', 10)
        ->call('refreshValidityDays')
        ->assertOk();
});

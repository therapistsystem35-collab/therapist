<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Filament\Admin\Pages\WaitingList;
use Livewire\Livewire;

it('allows admins to view waiting list entries in the admin panel', function (): void {
    $admin = User::factory()->admin()->create();

    WaitingListEntry::query()->create([
        'full_name' => 'Maya Clinic',
        'phone' => '+961 71 555 000',
        'phone_digits' => '96171555000',
        'email' => 'maya@example.com',
        'ip_address' => '10.0.0.1',
    ]);

    $this->actingAs($admin);

    Livewire::test(WaitingList::class)
        ->assertOk()
        ->assertSee('Waiting List')
        ->assertSee('Maya Clinic')
        ->assertSee('+961 71 555 000')
        ->assertSee('maya@example.com');
});

it('filters waiting list entries by search', function (): void {
    $admin = User::factory()->admin()->create();

    WaitingListEntry::query()->create([
        'full_name' => 'Alpha User',
        'phone' => '+961 70 111 111',
        'phone_digits' => '96170111111',
        'email' => null,
        'ip_address' => '10.0.0.2',
    ]);
    WaitingListEntry::query()->create([
        'full_name' => 'Beta User',
        'phone' => '+961 70 222 222',
        'phone_digits' => '96170222222',
        'email' => 'beta@example.com',
        'ip_address' => '10.0.0.3',
    ]);

    $this->actingAs($admin);

    Livewire::test(WaitingList::class)
        ->set('search', 'Beta')
        ->assertSee('Beta User')
        ->assertDontSee('Alpha User');
});

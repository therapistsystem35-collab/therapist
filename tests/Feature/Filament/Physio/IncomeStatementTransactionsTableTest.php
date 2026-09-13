<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\IncomeStatementTransactionsTable;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    (new TransactionCategorySeeder())->run();
});

it('mounts the income statement transactions table island for a therapist', function (): void {
    $user = User::factory()->therapist()->create([
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->assertOk()
        ->assertSet('transactionsFilter', 'monthly');
});

it('dispatches transaction-saved after creating a transaction from the island', function (): void {
    $user = User::factory()->therapist()->create([
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    $category = TransactionCategory::firstOrCreate(
        ['therapist_id' => null, 'type' => 'income', 'name' => 'Session Fees'],
    );

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income')
        ->set('createData.transactionCategoryId', (string) $category->id)
        ->set('createData.description', 'Island create')
        ->set('createData.amount', '50')
        ->set('createData.transactionDate', now()->toDateString())
        ->call('saveTransaction')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');
});

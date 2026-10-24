<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Settings;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function physioSettingsCategoriesTherapist(string $email = 'settings-cats@example.com'): User
{
    $user = User::factory()->therapist()->create([
        'email' => $email,
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

beforeEach(function (): void {
    (new TransactionCategorySeeder)->run();
});

it('opens settings on the categories section from the query string', function (): void {
    $user = physioSettingsCategoriesTherapist('settings-cats-section@example.com');
    $this->actingAs($user);

    $this->get(Settings::getUrl(['section' => 'categories'], panel: 'physio'))
        ->assertOk()
        ->assertSee('Categories')
        ->assertSeeLivewire(PhysioSettingsCategoriesTab::class);
});

it('creates a custom category via saveCategoryForm and dispatches finance-categories-changed', function (): void {
    $user = physioSettingsCategoriesTherapist('settings-cats-create@example.com');
    $this->actingAs($user);

    Livewire::test(PhysioSettingsCategoriesTab::class)
        ->set('categoryFormData.name', 'My Custom Fee')
        ->set('categoryFormData.type', 'income')
        ->call('saveCategoryForm')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-form-modal');

    $cat = TransactionCategory::where('therapist_id', $user->id)
        ->where('name', 'My Custom Fee')
        ->first();

    expect($cat)->not->toBeNull()
        ->and($cat->type)->toBe(TransactionType::Income);
});

it('saveCategoryForm renames custom category and dispatches finance-categories-changed', function (): void {
    $user = physioSettingsCategoriesTherapist('settings-cats-rename@example.com');
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $user->id,
        'type' => 'expense',
        'name' => 'Old Label',
    ]);

    Livewire::test(PhysioSettingsCategoriesTab::class)
        ->call('setCategoryFilterType', 'expense')
        ->call('loadCategoryFormForEdit', $custom->id)
        ->set('categoryFormData.name', 'New Label')
        ->call('saveCategoryForm')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-form-modal');

    expect(TransactionCategory::find($custom->id)?->name)->toBe('New Label');
});

it('delete custom category dispatches finance-categories-changed with deleted id', function (): void {
    $user = physioSettingsCategoriesTherapist('settings-cats-delete@example.com');
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $user->id,
        'type' => 'expense',
        'name' => 'Disposable',
    ]);

    Livewire::test(PhysioSettingsCategoriesTab::class)
        ->call('openDeleteCategoryModal', $custom->id, 'Disposable')
        ->call('deleteCustomCategory')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-delete-modal');

    expect(TransactionCategory::find($custom->id))->toBeNull();
});

it('income statement accounting tab links to settings categories', function (): void {
    $user = physioSettingsCategoriesTherapist('settings-cats-income-link@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSee('Accounting')
        ->assertSee('Sessions')
        ->assertSee('Categories')
        ->assertSeeHtml("setIncomeView('accounting')")
        ->assertSeeHtml("setIncomeView('sessions')")
        ->assertDontSeeHtml("setIncomeView('manage')")
        ->assertDontSeeHtml("setIncomeView('transactions')");
});

<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\CompanyExpenses;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
});

it('records a company expense at the amount the server stores', function (): void {
    $admin = User::factory()->admin()->create();

    $categoryId = $this->actingAs($admin)
        ->postJson('/api/admin/company-expenses/categories', ['name' => 'Hosting'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Hosting')
        ->json('data.id');

    $created = $this->postJson('/api/admin/company-expenses', [
        'expense_category_id' => $categoryId,
        'payee' => 'Cloudflare',
        'description' => 'Monthly edge bill',
        'amount' => 12.5,
        'paid_at' => '2026-10-01',
    ])->assertOk()
        ->assertJsonPath('data.amount', '12.50')
        ->assertJsonPath('data.amount_label', '$12.50')
        ->assertJsonPath('data.payee', 'Cloudflare')
        ->assertJsonPath('data.paid_at_label', 'Oct 1, 2026');

    $expenseId = (int) CompanyExpense::query()->value('id');
    expect(EncryptedId::decode($created->json('data.id')))->toBe($expenseId)
        ->and((float) CompanyExpense::query()->value('amount'))->toBe(12.5);

    $this->getJson('/api/admin/company-expenses')
        ->assertOk()
        ->assertJsonPath('data.expenses.0.amount_label', '$12.50')
        ->assertJsonPath('meta.total', 1);

    $this->putJson('/api/admin/company-expenses/'.$created->json('data.id'), [
        'expense_category_id' => $categoryId,
        'payee' => 'Cloudflare Inc',
        'amount' => 12.5,
        'paid_at' => '2026-10-01',
    ])->assertOk()->assertJsonPath('data.payee', 'Cloudflare Inc');

    $this->deleteJson('/api/admin/company-expenses/'.$created->json('data.id'))
        ->assertOk()
        ->assertJsonPath('message', 'Expense deleted');

    expect(CompanyExpense::query()->count())->toBe(0);
});

it('rejects an expense amount outside the ledger rules', function (): void {
    $admin = User::factory()->admin()->create();
    $categoryId = $this->actingAs($admin)
        ->postJson('/api/admin/company-expenses/categories', ['name' => 'Hosting'])
        ->json('data.id');

    $this->postJson('/api/admin/company-expenses', [
        'expense_category_id' => $categoryId,
        'payee' => 'Cloudflare',
        'amount' => 0,
        'paid_at' => '2026-10-01',
    ])->assertStatus(422)->assertJsonValidationErrors('amount');

    $this->postJson('/api/admin/company-expenses', [
        'expense_category_id' => $categoryId,
        'payee' => '',
        'amount' => 10,
        'paid_at' => '2026-10-01',
    ])->assertStatus(422)->assertJsonValidationErrors('payee');

    expect(CompanyExpense::query()->count())->toBe(0);
});

it('forbids a therapist from company expenses and analytics', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/company-expenses')
        ->assertForbidden();

    $this->getJson('/api/admin/analytics')->assertForbidden();
    $this->getJson('/api/admin/analytics/sections/kpi_primary')->assertForbidden();
});

it('rejects an incomplete company expense date range', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/company-expenses?preset=custom&date_from=2026-10-01')
        ->assertStatus(422)
        ->assertJsonValidationErrors('date_from');
});

it('redirects the company expenses and analytics pages to the react preview', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get('/admin-dashboard/company-expenses')
        ->assertRedirect('/next/admin-dashboard/company-expenses');
    $this->get('/admin-dashboard/analytics')
        ->assertRedirect('/next/admin-dashboard/analytics');

    Livewire::actingAs($admin)->test(CompanyExpenses::class)->assertSuccessful();
    Livewire::actingAs($admin)->test(Analytics::class)->assertSuccessful();
});

it('serves analytics sections from the admin analytics service', function (): void {
    $admin = User::factory()->admin()->create();

    $meta = $this->actingAs($admin)
        ->getJson('/api/admin/analytics?period=30_days&compare=1')
        ->assertOk()
        ->assertJsonPath('data.sections', AdminAnalyticsService::SECTIONS);

    expect($meta->json('data.summary'))->not->toBe('');

    $section = $this->getJson('/api/admin/analytics/sections/kpi_primary?period=30_days&compare=1')
        ->assertOk();

    expect($section->json('data.cards'))->toBeArray()
        ->and($section->json('data.cards'))->not->toBeEmpty()
        ->and(json_encode($section->json('data')))->not->toContain('profile_id');

    $this->getJson('/api/admin/analytics?period=not-a-range')->assertStatus(422);
    $this->getJson('/api/admin/analytics/sections/not-a-section')->assertNotFound();
});

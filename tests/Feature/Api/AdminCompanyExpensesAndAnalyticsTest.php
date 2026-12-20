<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('records a company expense at the amount the server stores', function (): void {
    $admin = User::factory()->admin()->create();

    $categoryId = $this->actingAs($admin)
        ->postJson('/api/admin/company-expenses/categories', ['name' => 'Hosting'])
        ->assertCreated()
        ->json('data.id');

    $expenseId = $this->postJson('/api/admin/company-expenses', [
        'expense_category_id' => $categoryId,
        'payee' => 'Cloudflare',
        'description' => 'Monthly edge bill',
        'amount' => 12.5,
        'paid_at' => '2026-10-01',
    ])->assertCreated()->json('data.id');

    expect(EncryptedId::decode($expenseId))->toBe((int) CompanyExpense::query()->value('id'))
        ->and((float) CompanyExpense::query()->value('amount'))->toBe(12.5);

    $this->getJson('/api/admin/company-expenses')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'expenses' => [['id', 'category_id', 'category_name', 'payee', 'description', 'description_short', 'amount', 'amount_label', 'paid_at', 'paid_at_label']],
                'categories' => [['id', 'name', 'is_active']],
                'filters' => ['category', 'preset', 'date_from', 'date_to', 'has_active_filters'],
            ],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ])
        ->assertJsonPath('data.expenses.0.id', fn (string $id): bool => EncryptedId::decode($id) === EncryptedId::decode($expenseId))
        ->assertJsonPath('data.expenses.0.amount', '12.50')
        ->assertJsonPath('data.expenses.0.amount_label', '$12.50')
        ->assertJsonPath('data.expenses.0.payee', 'Cloudflare')
        ->assertJsonPath('data.expenses.0.paid_at_label', 'Oct 1, 2026')
        ->assertJsonPath('data.categories.0.name', 'Hosting')
        ->assertJsonPath('meta.total', 1);

    $this->putJson('/api/admin/company-expenses/'.$expenseId, [
        'expense_category_id' => $categoryId,
        'payee' => 'Cloudflare Inc',
        'amount' => 12.5,
        'paid_at' => '2026-10-01',
    ])->assertOk()->assertExactJson(['data' => ['updated' => true]]);

    expect(CompanyExpense::query()->value('payee'))->toBe('Cloudflare Inc');

    $this->deleteJson('/api/admin/company-expenses/'.$expenseId)
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect(CompanyExpense::query()->count())->toBe(0);
});

it('renames and deactivates an expense category', function (): void {
    $admin = User::factory()->admin()->create();
    $categoryId = $this->actingAs($admin)
        ->postJson('/api/admin/company-expenses/categories', ['name' => 'Hosting'])
        ->json('data.id');

    $this->putJson('/api/admin/company-expenses/categories/'.$categoryId, ['name' => '', 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->putJson('/api/admin/company-expenses/categories/'.$categoryId, ['name' => 'Cloud', 'is_active' => true])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    $this->postJson('/api/admin/company-expenses/categories/'.$categoryId.'/deactivate')
        ->assertOk()
        ->assertExactJson(['data' => ['is_active' => false]]);

    $this->getJson('/api/admin/company-expenses')
        ->assertJsonPath('data.categories.0.name', 'Cloud')
        ->assertJsonPath('data.categories.0.is_active', false);
});

it('rejects an expense with an unknown category', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/company-expenses', [
            'expense_category_id' => 'not-a-real-id',
            'payee' => 'Cloudflare',
            'amount' => 10,
            'paid_at' => '2026-10-01',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['expense_category_id']);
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
    $this->postJson('/api/admin/company-expenses/categories', ['name' => 'Hosting'])->assertForbidden();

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
        ->assertOk()->assertSee('id="root"', false);
    $this->get('/admin-dashboard/analytics')
        ->assertOk()->assertSee('id="root"', false);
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

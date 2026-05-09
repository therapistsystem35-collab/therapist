<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ActivityLogs;
use Livewire\Livewire;

it('renders the activity logs page with insights and table headers', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(ActivityLogs::class)
        ->assertSuccessful()
        ->assertSee('Events today')
        ->assertSee('Plan changes (7 days)')
        ->assertSee('Signed-in actors (7 days)')
        ->assertSee('System-origin (7 days)')
        ->assertSee('Date/Time')
        ->assertSee('Action');
});

it('returns logs content over HTTP at admin-dashboard/logs', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/logs');

    $response->assertOk();
    $response->assertSee('Events today', false);
    $response->assertSee('admin-page-shell', false);
    $response->assertSee('logs-page__insights', false);
});

it('caps paginated total at maxPages times perPage', function () {
    for ($i = 0; $i < 120; $i++) {
        AuditLog::query()->create([
            'user_id' => null,
            'action' => 'cap.probe',
            'entity_type' => null,
            'entity_id' => null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => null,
            'user_agent' => null,
        ]);
    }

    $paginator = app(IAuditLogRepository::class)->paginateForAdminTable(
        page: 1,
        perPage: 50,
        maxPages: 2,
        search: null,
        roleFilter: null,
        actionKey: null,
        datePreset: 'all',
        dateFrom: null,
        dateTo: null,
    );

    expect($paginator->total())->toBe(100)
        ->and($paginator->lastPage())->toBe(2);
});

it('shows fifty rows per page with pagination controls', function () {
    $admin = User::factory()->admin()->create();

    for ($i = 0; $i < 52; $i++) {
        AuditLog::query()->create([
            'user_id' => null,
            'action' => 'page.probe',
            'entity_type' => null,
            'entity_id' => null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => null,
            'user_agent' => null,
        ]);
    }

    $this->actingAs($admin);

    Livewire::test(ActivityLogs::class)
        ->assertSuccessful()
        ->assertSee('Page 1 of 2')
        ->call('gotoPage', 2)
        ->assertSee('Page 2 of 2');
});

it('shows filters and the detail trigger when audit rows exist', function () {
    $admin = User::factory()->admin()->create();

    AuditLog::query()->create([
        'user_id' => $admin->getKey(),
        'action' => 'subscription_plan.created',
        'entity_type' => SubscriptionPlan::class,
        'entity_id' => 1,
        'old_values' => null,
        'new_values' => ['name' => 'Basic'],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PHPUnit',
    ]);

    $this->actingAs($admin);

    Livewire::test(ActivityLogs::class)
        ->assertSuccessful()
        ->assertSee('All time', false)
        ->assertSee('subscription_plan.created', false)
        ->assertSee('View log details', false);
});

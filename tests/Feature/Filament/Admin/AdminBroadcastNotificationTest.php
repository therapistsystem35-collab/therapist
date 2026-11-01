<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Notifications as AdminNotifications;
use App\Filament\Physio\Pages\Notifications as PhysioNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['theralink.react_preview' => false]);
});

it('anchors the broadcast control to the admin notifications header slot', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(AdminNotifications::class)
        ->assertSeeHtml('data-admin-notifications-header-actions')
        ->assertSeeHtml('data-admin-notifications-broadcast')
        ->assertSee('Broadcast');
});

it('does not show the broadcast control on the physio notifications page', function (): void {
    $therapist = User::factory()->therapist()->create();

    Livewire::actingAs($therapist)
        ->test(PhysioNotifications::class)
        ->assertDontSeeHtml('data-admin-notifications-broadcast')
        ->assertDontSeeHtml('data-admin-notifications-header-actions');
});

it('previews recipients via resolveBroadcastRecipientIds and queues a bulk send', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $therapistA = User::factory()->therapist()->create(['is_active' => true]);
    $therapistB = User::factory()->therapist()->create(['is_active' => true]);
    User::factory()->patient()->create(['is_active' => true]);

    $component = Livewire::actingAs($admin)
        ->test(AdminNotifications::class)
        ->set('broadcastData.audience', 'all_therapists')
        ->assertSet('broadcastRecipientPreviewCount', 2)
        ->set('broadcastData.title', 'Hello therapists')
        ->set('broadcastData.message', 'Please update your availability.')
        ->call('prepareBroadcast')
        ->assertDispatched('open-broadcast-confirm')
        ->call('confirmBroadcastSend')
        ->assertDispatched('close-broadcast-modal');

    expect($component->get('broadcastData.title'))->toBe('')
        ->and(AuditLog::query()->where('action', 'admin.broadcast_notification_sent')->count())->toBe(1);

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $therapistA, $therapistB): bool {
        return $job->fromUserId === (int) $admin->id
            && collect($job->recipientUserIds)->sort()->values()->all()
                === collect([(int) $therapistA->id, (int) $therapistB->id])->sort()->values()->all();
    });
});

it('previews and sends therapists-by-plan broadcasts', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $starterPlan = SubscriptionPlan::factory()->create(['name' => 'Starter']);
    $basicPlan = SubscriptionPlan::factory()->create(['name' => 'Basic']);

    $starterTherapist = User::factory()->therapist()->create(['is_active' => true]);
    $basicTherapist = User::factory()->therapist()->create(['is_active' => true]);
    User::factory()->therapist()->create(['is_active' => true]);

    Subscription::factory()->create([
        'therapist_id' => $starterTherapist->id,
        'plan_id' => $starterPlan->id,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $basicTherapist->id,
        'plan_id' => $basicPlan->id,
    ]);

    Livewire::actingAs($admin)
        ->test(AdminNotifications::class)
        ->set('broadcastData.audience', 'therapists_by_plan')
        ->assertSet('broadcastRecipientPreviewCount', 0)
        ->set('broadcastData.plan_id', (string) $starterPlan->id)
        ->assertSet('broadcastRecipientPreviewCount', 1)
        ->assertSee('Therapists on plan')
        ->assertSee('Starter')
        ->set('broadcastData.title', 'Starter update')
        ->set('broadcastData.message', 'Check your inbox.')
        ->call('prepareBroadcast')
        ->assertDispatched('open-broadcast-confirm')
        ->call('confirmBroadcastSend')
        ->assertDispatched('close-broadcast-modal');

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $starterTherapist): bool {
        return $job->fromUserId === (int) $admin->id
            && $job->recipientUserIds === [(int) $starterTherapist->id];
    });
});

it('supports multi-select specific users with chip remove and matching preview count', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $a = User::factory()->patient()->create(['is_active' => true, 'first_name' => 'Nora', 'last_name' => 'One']);
    $b = User::factory()->therapist()->create(['is_active' => true, 'first_name' => 'Nora', 'last_name' => 'Two']);
    $c = User::factory()->patient()->create(['is_active' => true, 'first_name' => 'Nora', 'last_name' => 'Three']);

    $component = Livewire::actingAs($admin)
        ->test(AdminNotifications::class)
        ->set('broadcastData.audience', 'specific_user')
        ->set('broadcastData.user_search', 'Nora')
        ->call('selectBroadcastUser', (int) $a->id)
        ->call('selectBroadcastUser', (int) $b->id)
        ->call('selectBroadcastUser', (int) $c->id)
        ->assertSet('broadcastRecipientPreviewCount', 3)
        ->assertSee('Nora One · patient')
        ->assertSee('Nora Two · therapist')
        ->assertSee('Nora Three · patient')
        ->call('removeBroadcastUser', (int) $b->id)
        ->assertSet('broadcastRecipientPreviewCount', 2)
        ->assertDontSee('Nora Two · therapist')
        ->set('broadcastData.title', 'Direct')
        ->set('broadcastData.message', 'Hello selected')
        ->call('prepareBroadcast')
        ->assertNotDispatched('open-broadcast-confirm')
        ->assertDispatched('close-broadcast-modal');

    expect(collect($component->get('broadcastSelectedUsers'))->pluck('id')->all())->toBe([]);

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $a, $c): bool {
        return $job->fromUserId === (int) $admin->id
            && $job->recipientUserIds === [(int) $a->id, (int) $c->id];
    });
});

it('excludes already-selected users from subsequent search results', function (): void {
    $picked = User::factory()->patient()->create([
        'is_active' => true,
        'first_name' => 'Shared',
        'last_name' => 'Name',
        'phone' => '+96170999001',
    ]);
    $other = User::factory()->patient()->create([
        'is_active' => true,
        'first_name' => 'Shared',
        'last_name' => 'Other',
        'phone' => '+96170999002',
    ]);

    $results = app(NotificationService::class)
        ->searchBroadcastUsers('Shared', 8, [(int) $picked->id]);

    expect(collect($results)->pluck('id')->all())->toContain((int) $other->id)
        ->and(collect($results)->pluck('id')->all())->not->toContain((int) $picked->id);
});

it('searchBroadcastUsers excludes inactive users but includes admins', function (): void {
    $admin = User::factory()->admin()->create([
        'is_active' => true,
        'first_name' => 'Ops',
        'last_name' => 'Admin',
        'phone' => '+96170111000',
    ]);
    User::factory()->therapist()->create([
        'is_active' => false,
        'first_name' => 'Ops',
        'last_name' => 'Inactive',
        'phone' => '+96170111001',
    ]);

    $results = app(NotificationService::class)
        ->searchBroadcastUsers('Ops', 8);

    expect(collect($results)->pluck('id')->all())->toContain((int) $admin->id)
        ->and(collect($results)->pluck('id')->all())->toHaveCount(1);
});

it('redirects the admin notifications page to the react preview', function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/notifications')
        ->assertRedirect('/next/admin-dashboard/notifications');
});

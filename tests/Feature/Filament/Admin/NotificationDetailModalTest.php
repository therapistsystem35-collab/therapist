<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Notifications;
use Livewire\Livewire;

function adminNotifCreate(int $toUserId, int $fromUserId, array $overrides = []): Notification
{
    $status = $overrides['status'] ?? 'unread';

    return Notification::query()->create(array_merge([
        'from_user_id' => $fromUserId,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Therapist registered',
        'message' => 'A new therapist completed onboarding.',
        'body' => 'A new therapist completed onboarding.',
        'type' => 'patient_created',
        'status' => $status,
        'read_at' => $status === 'read' ? now() : null,
        'severity' => 'info',
    ], $overrides));
}

describe('Admin notification detail modal', function (): void {
    it('opens detail for an owned notification and shows full content', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $notification = adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Storage quota warning',
            'body' => 'Clinic storage is approaching the plan limit.',
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertSee('Storage quota warning')
            ->assertSee('Clinic storage is approaching the plan limit.');
    });

    it('marks an unread notification as read when opening detail', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $notification = adminNotifCreate((int) $admin->id, (int) $sender->id);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertDispatched('refresh-sidebar');

        expect($notification->fresh()->read_at)->not->toBeNull();
        expect(Notifications::getNavigationBadge())->toBeNull();
    });

    it('updates unread count live when opening a notification', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $unread = adminNotifCreate((int) $admin->id, (int) $sender->id, ['title' => 'Unread notice']);
        adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Already read',
            'status' => 'read',
            'read_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->assertSet('unreadCount', 1)
            ->call('openNotificationDetail', $unread->id)
            ->assertSet('unreadCount', 0);
    });

    it('shows Cancel instead of Clear in the bulk selection bar', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $notification = adminNotifCreate((int) $admin->id, (int) $sender->id);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->set('selectedIds', [(string) $notification->id])
            ->assertSee('Cancel')
            ->assertDontSee('>Clear<');
    });

    it('mark all as read marks every unread notification regardless of date filter', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $recent = adminNotifCreate((int) $admin->id, (int) $sender->id, ['title' => 'Recent unread']);
        $older = adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Older unread',
            'created_at' => now()->subMonths(2),
            'updated_at' => now()->subMonths(2),
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->call('setDateRange', 'today')
            ->call('markAllAsRead')
            ->assertOk();

        expect($recent->fresh()->read_at)->not->toBeNull();
        expect($older->fresh()->read_at)->not->toBeNull();
    });

    it('renders gmail-style inbox row markup', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Inbox row subject',
            'body' => 'Preview line for the inbox row.',
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->assertSeeHtml('notif-item__subject')
            ->assertSeeHtml('notif-item__preview')
            ->assertSeeHtml('openNotificationDetail(')
            ->assertSeeHtml('notif-toolbar')
            ->assertSeeHtml('notif-period-pills')
            ->assertSeeHtml('Notification filters')
            ->assertSeeHtml('wire:click="bulkMarkAsRead"')
            ->assertDontSeeHtml('notif-filter-tabs');
    });

    it('dispatches a direct download for a still-downloadable export_ready notification', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $notification = adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Export Ready',
            'type' => 'export_ready',
            'metadata' => [
                'action_url' => 'https://example.test/admin-dashboard/therapist-exports/1/download',
                'action_expires_at' => now()->addHours(48)->toIso8601String(),
            ],
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', null)
            ->assertDispatched('download-notification-export', url: 'https://example.test/admin-dashboard/therapist-exports/1/download')
            ->assertNotDispatched('open-notification-detail');

        expect($notification->fresh()->read_at)->not->toBeNull();
    });

    it('opens expired export_ready notifications without a Download action', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        $notification = adminNotifCreate((int) $admin->id, (int) $sender->id, [
            'title' => 'Export Ready',
            'type' => 'export_ready',
            'metadata' => [
                'action_url' => 'https://example.test/admin-dashboard/therapist-exports/1/download',
                'action_expires_at' => now()->subHour()->toIso8601String(),
            ],
        ]);

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertDispatched('open-notification-detail')
            ->assertNotDispatched('download-notification-export')
            ->assertDontSeeHtml('https://example.test/admin-dashboard/therapist-exports/1/download')
            ->assertSee('This download link has expired. Please request a new export.')
            ->assertDontSee('Download');
    });

    it('paginates admin notifications at 50 per page', function (): void {
        $admin = User::factory()->admin()->create();
        $sender = User::factory()->admin()->create();

        for ($i = 1; $i <= 55; $i++) {
            adminNotifCreate((int) $admin->id, (int) $sender->id, [
                'title' => "Admin notice {$i}",
            ]);
        }

        $this->actingAs($admin);

        Livewire::test(Notifications::class)
            ->assertSet('currentPage', 1)
            ->assertSeeHtml('notif-pagination-wrap')
            ->tap(function ($component): void {
                expect($component->get('notifications')->count())->toBe(50)
                    ->and($component->get('lastPage'))->toBe(2);
            })
            ->call('gotoPage', 2)
            ->assertSet('currentPage', 2)
            ->tap(function ($component): void {
                expect($component->get('notifications')->count())->toBe(5);
            });
    });
});

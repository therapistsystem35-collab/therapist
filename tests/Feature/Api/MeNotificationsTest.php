<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Users\Models\User;

function notificationFor(User $user, array $overrides = []): Notification
{
    return Notification::factory()->unread()->create(array_merge([
        'to_user_id' => $user->id,
        'user_id' => $user->id,
        'title' => 'Portal update',
        'message' => 'Your report is ready',
        'body' => 'Your report is ready',
        'status' => 'unread',
        'read_at' => null,
    ], $overrides));
}

function notificationUrl(int $id): string
{
    return '/api/me/notifications/'.rawurlencode(EncryptedId::encode($id));
}

describe('shared notifications API', function (): void {
    it('returns 401 for a guest', function (): void {
        $this->getJson('/api/me/notifications')->assertUnauthorized();
    });

    it('lists a therapist inbox without another therapist row', function (): void {
        $therapist = User::factory()->therapist()->create();
        $other = User::factory()->therapist()->create();
        notificationFor($therapist, ['title' => 'New patient']);
        notificationFor($other, ['title' => 'Someone else']);

        $this->actingAs($therapist)
            ->getJson('/api/me/notifications')
            ->assertOk()
            ->assertJsonPath('data.rows.0.title', 'New patient')
            ->assertJsonPath('meta.total', 1);
    });

    it('lists the signed-in user inbox and hides raw ids', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        $notification = notificationFor($user);

        $response = $this->actingAs($user)->getJson('/api/me/notifications')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'rows' => [['id', 'title', 'preview', 'from', 'type', 'unread', 'createdAt', 'dateLabel', 'fullDate', 'group', 'exportReady', 'exportFailed']],
                    'counts' => ['total', 'unread', 'system', 'activity'],
                    'globalUnread',
                ],
                'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            ]);

        $response->assertJsonPath('data.rows.0.title', 'Portal update')
            ->assertJsonPath('data.rows.0.preview', 'Your report is ready')
            ->assertJsonPath('data.rows.0.unread', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.globalUnread', 1);

        expect(EncryptedId::decode($response->json('data.rows.0.id')))->toBe((int) $notification->id)
            ->and($response->json('data.rows.0'))->not->toHaveKey('user_id');
    });

    it('marks a notification read when it is opened and refuses someone else', function (): void {
        $owner = User::factory()->patient()->create(['is_active' => true]);
        $other = User::factory()->patient()->create(['is_active' => true]);
        $notification = notificationFor($owner);

        $this->actingAs($other)->getJson(notificationUrl((int) $notification->id))->assertForbidden();

        $this->actingAs($owner)
            ->getJson(notificationUrl((int) $notification->id))
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'notification' => ['id', 'title', 'body', 'subtitle', 'type'],
                'downloadUrl', 'actionUrl', 'actionExpired',
            ]])
            ->assertJsonPath('data.notification.title', 'Portal update')
            ->assertJsonPath('data.actionExpired', false)
            ->assertJsonPath('data.downloadUrl', null);

        expect($notification->fresh()->read_at)->not->toBeNull();
    });

    it('answers an expired export link as expired, without a download url', function (): void {
        $user = User::factory()->therapist()->create();
        $notification = notificationFor($user, [
            'type' => 'export_ready',
            'metadata' => ['action_url' => 'https://example.test/export.pdf', 'action_expires_at' => now()->subHour()->toIso8601String()],
        ]);

        $this->actingAs($user)
            ->getJson(notificationUrl((int) $notification->id))
            ->assertOk()
            ->assertJsonPath('data.downloadUrl', null)
            ->assertJsonPath('data.actionUrl', 'https://example.test/export.pdf')
            ->assertJsonPath('data.actionExpired', true);
    });

    it('marks selected notifications read and marks every unread notification read', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        $first = notificationFor($user, ['title' => 'First']);
        $second = notificationFor($user, ['title' => 'Second']);

        $this->actingAs($user)
            ->postJson('/api/me/notifications/read', [
                'ids' => [EncryptedId::encode((int) $first->id)],
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($first->fresh()->read_at)->not->toBeNull()
            ->and($second->fresh()->read_at)->toBeNull();

        $this->actingAs($user)->postJson('/api/me/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($second->fresh()->read_at)->not->toBeNull();
    });

    it('deletes the selected notification and refuses another user', function (): void {
        $owner = User::factory()->patient()->create(['is_active' => true]);
        $other = User::factory()->patient()->create(['is_active' => true]);
        $notification = notificationFor($owner);

        $this->actingAs($other)
            ->deleteJson('/api/me/notifications', [
                'ids' => [EncryptedId::encode((int) $notification->id)],
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->deleteJson('/api/me/notifications', [
                'ids' => [EncryptedId::encode((int) $notification->id)],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->actingAs($owner)
            ->getJson('/api/me/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    });

    it('filters by tab, period, search, and paginates', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        notificationFor($user, ['title' => 'Unread system', 'type' => 'storage_80']);
        notificationFor($user, [
            'title' => 'Older activity',
            'type' => 'therapist_linked',
            'status' => 'read',
            'read_at' => now()->subDay(),
            'created_at' => now()->subDays(10),
        ]);
        notificationFor($user, ['title' => 'Findable phrase XYZ', 'type' => 'therapist_linked']);

        $this->actingAs($user)
            ->getJson('/api/me/notifications?tab=unread')
            ->assertOk()
            ->assertJsonPath('data.counts.unread', 2);

        $this->actingAs($user)
            ->getJson('/api/me/notifications?tab=system')
            ->assertOk()
            ->assertJsonPath('data.rows.0.title', 'Unread system');

        $this->actingAs($user)
            ->getJson('/api/me/notifications?search=Findable')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.rows.0.title', 'Findable phrase XYZ');

        $this->actingAs($user)
            ->getJson('/api/me/notifications?range=today')
            ->assertOk();

        $this->actingAs($user)
            ->getJson('/api/me/notifications?page=1')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1);
    });

    it('marks all filtered notifications read and deletes all filtered', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        $keep = notificationFor($user, ['title' => 'Keep me', 'type' => 'storage_80']);
        $gone = notificationFor($user, ['title' => 'Drop me', 'type' => 'therapist_linked']);

        $this->actingAs($user)
            ->postJson('/api/me/notifications/read', [
                'allFiltered' => [
                    'tab' => 'activity',
                    'range' => 'all_time',
                    'from' => null,
                    'to' => null,
                    'search' => '',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($gone->fresh()->read_at)->not->toBeNull()
            ->and($keep->fresh()->read_at)->toBeNull();

        $this->actingAs($user)
            ->deleteJson('/api/me/notifications', [
                'allFiltered' => [
                    'tab' => 'activity',
                    'range' => 'all_time',
                    'from' => null,
                    'to' => null,
                    'search' => '',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        expect(Notification::query()->whereKey($gone->id)->exists())->toBeFalse()
            ->and(Notification::query()->whereKey($keep->id)->exists())->toBeTrue();
    });

    it('rejects unknown filters on their field names', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);

        $this->actingAs($user)
            ->getJson('/api/me/notifications?tab=archived&range=forever&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tab', 'range', 'page']);

        $this->actingAs($user)
            ->postJson('/api/me/notifications/read', ['allFiltered' => ['tab' => 'archived']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['allFiltered.tab']);
    });

    it('shows the page past the end as the last page', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        notificationFor($user);

        $this->actingAs($user)
            ->getJson('/api/me/notifications?page=9')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('data.rows.0.title', 'Portal update');
    });

    it('ignores a one-character search', function (): void {
        $user = User::factory()->patient()->create(['is_active' => true]);
        notificationFor($user, ['title' => 'Portal update']);

        $this->actingAs($user)
            ->getJson('/api/me/notifications?search=p')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    });
});

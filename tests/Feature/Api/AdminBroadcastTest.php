<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->withoutVite();
});

it('refuses the broadcast endpoints to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/notifications/broadcast')
        ->assertForbidden();
});

it('lists active plans and previews a recipient count without numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->therapist()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/notifications/broadcast')
        ->assertOk()
        ->assertJsonStructure(['data' => ['plans']]);

    $this->actingAs($admin)
        ->postJson('/api/admin/notifications/broadcast/preview', [
            'audience' => 'all_users',
        ])
        ->assertOk()
        ->assertJsonPath('data.count', 1);
});

it('searches users by encrypted id and queues a specific-user broadcast', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Nora',
        'last_name' => 'Searchable',
        'email' => 'nora.searchable@theralink.test',
    ]);

    $search = $this->actingAs($admin)
        ->getJson('/api/admin/notifications/broadcast/users?q=Nora')
        ->assertOk();

    $id = $search->json('data.0.id');

    expect($id)->toBeString()
        ->and(EncryptedId::decode($id))->toBe((int) $therapist->id)
        ->and($search->json('data.0'))->not->toHaveKey('id', (string) $therapist->id);

    $this->actingAs($admin)
        ->postJson('/api/admin/notifications/broadcast', [
            'audience' => 'specific_user',
            'title' => 'Clinic closed Friday',
            'message' => 'We reopen Monday.',
            'user_ids' => [$id],
        ])
        ->assertOk()
        ->assertJsonPath('data.recipient_count', 1);

    Queue::assertPushed(BroadcastNotificationsJob::class);
});

it('rejects a broadcast with no title', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/notifications/broadcast', [
            'audience' => 'all_users',
            'title' => '',
            'message' => 'Hello',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);
});

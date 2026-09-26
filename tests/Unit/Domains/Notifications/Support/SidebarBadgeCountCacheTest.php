<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\NotificationUnreadCountCache;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\PublicIntake\Submissions\Support\ContactUnviewedCountCache;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('caches notification unread counts per user for the sidebar TTL', function (): void {
    $user = User::factory()->admin()->create();
    $from = User::factory()->admin()->create();

    Notification::query()->create([
        'from_user_id' => $from->id,
        'to_user_id' => $user->id,
        'user_id' => $user->id,
        'title' => 'Cached unread',
        'message' => 'Body',
        'body' => 'Body',
        'type' => 'patient_created',
        'status' => 'unread',
        'read_at' => null,
        'severity' => null,
    ]);

    $service = app(NotificationService::class);
    NotificationUnreadCountCache::forget((int) $user->id);

    expect($service->unreadCount((int) $user->id))->toBe(1);

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect($service->unreadCount((int) $user->id))->toBe(1);

    $notificationQueries = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'notifications'),
    );

    expect($notificationQueries)->toHaveCount(0);

    NotificationUnreadCountCache::forget((int) $user->id);
});

it('caches contact unviewed counts for the sidebar TTL', function (): void {
    ContactSubmission::query()->update(['viewed_at' => now()]);
    ContactSubmission::query()->create([
        'name' => 'Cache Unviewed',
        'email' => 'cache.unviewed@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'Subject',
        'message' => 'Message',
        'submitted_at' => now(),
    ]);
    ContactUnviewedCountCache::forget();

    $service = app(ContactSubmissionAdminService::class);
    expect($service->getUnviewedCount())->toBe(1);

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect($service->getUnviewedCount())->toBe(1);

    $contactQueries = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'contact_submission'),
    );

    expect($contactQueries)->toHaveCount(0);

    ContactUnviewedCountCache::forget();
});

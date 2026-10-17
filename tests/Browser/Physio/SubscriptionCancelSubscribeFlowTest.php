<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;
use Tests\Browser\Support\DomClick;

/**
 * Latest subscription UX: cancel → Alpine gate unlock → subscribe modal (demo checkout).
 * Catches the subscribeLocked desync that Feature Livewire alone can miss.
 */
test('physio cancel unlocks subscribe and opens confirm modal without refresh', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-sub-cancel@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $activePlan = SubscriptionPlan::factory()->create([
        'name' => 'E2e Active Plan',
        'price' => 79.0,
        'is_active' => true,
        'has_1_month' => true,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $activePlan->id,
        'duration' => 1,
        'total_price' => 79.00,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'E2e Renewal Plan',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => true,
        'max_patients' => 40,
        'max_storage_mb' => 512,
    ]);

    $page = AuthBrowser::openDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(SubscriptionPage::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Manage your plan, usage, and billing history.')
        ->assertSee('Change plan')
        ->assertSee('Manage');

    DomClick::text($page, 'Manage');
    DomClick::text($page, 'Cancel subscription');
    $page->assertSee('What happens when you cancel')
        ->assertSee('Confirm cancellation');

    DomClick::text($page, 'Confirm cancellation');
    $page->assertSee('Change plan');

    DomClick::text($page, 'Change plan');
    $page->assertSee('Switch to E2e Renewal Plan')
        ->assertDontSee('Renewal locked');
    DomClick::selector($page, 'article[aria-label="E2e Renewal Plan plan card"] button.plans-view-mode__subscribe-btn');
    $page->assertSee('Confirm subscription')
        ->assertSee('Confirm & subscribe')
        ->assertSee('Demo checkout completes instantly');
})->group('e2e', 'e2e-phase-9');

test('physio demo subscribe from unlocked plan shows thank you chrome', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-sub-demo@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'E2e Demo Checkout Plan',
        'price' => 40.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
    ]);

    $page = AuthBrowser::openDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(SubscriptionPage::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Change plan');

    DomClick::text($page, 'Change plan');
    $page->assertSee('E2e Demo Checkout Plan')
        ->assertSee('Switch to E2e Demo Checkout Plan');
    DomClick::selector($page, 'article[aria-label="E2e Demo Checkout Plan plan card"] button.plans-view-mode__subscribe-btn');
    $page->assertSee('Confirm subscription');
    DomClick::text($page, 'Confirm & subscribe');
    $page->assertSee('Thank you!');
})->group('e2e', 'e2e-phase-9');

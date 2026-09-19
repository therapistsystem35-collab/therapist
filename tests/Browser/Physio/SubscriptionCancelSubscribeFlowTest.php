<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;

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

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(SubscriptionPage::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Compare plans and manage your TheraLink subscription.')
        ->assertSee('Renewal locked')
        ->assertSee('Cancel subscription')
        ->click('Cancel subscription')
        ->assertSee('What happens when you cancel')
        ->assertSee('Confirm cancellation')
        ->click('Confirm cancellation')
        ->assertSee('Subscribe')
        ->assertDontSee('Renewal locked')
        ->click('article[aria-label="E2e Renewal Plan plan card"] button.plans-view-mode__subscribe-btn')
        ->assertSee('Confirm subscription')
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

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(SubscriptionPage::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('E2e Demo Checkout Plan')
        ->assertSee('Subscribe')
        ->click('article[aria-label="E2e Demo Checkout Plan plan card"] button.plans-view-mode__subscribe-btn')
        ->assertSee('Confirm subscription')
        ->click('Confirm & subscribe')
        ->assertSee('Thank you!');
})->group('e2e', 'e2e-phase-9');

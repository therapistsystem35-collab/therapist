<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Actions\CancelTherapistAddonAction;
use App\Domains\Subscriptions\Addons\Actions\PurchaseTherapistAddonAction;
use App\Domains\Subscriptions\Addons\DTO\CancelTherapistAddonData;
use App\Domains\Subscriptions\Addons\DTO\PurchaseTherapistAddonData;
use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Addons\Services\AddonAccessService;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function therapistDetailsAiTherapist(): TherapistProfile
{
    $user = User::factory()->therapist()->create(['is_active' => true]);

    return TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
}

it('activates ai assistant immediately from admin therapist details', function (): void {
    config(['ai-assistant.enabled' => true]);

    $admin = User::factory()->admin()->create();
    $profile = therapistDetailsAiTherapist();

    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSuccessful()
        ->assertSee('AI Assistant')
        ->assertSeeHtml('therapist-details__section-card therapist-details__section-card--subscription')
        ->call('activateAiAssistantAddon')
        ->assertNotified('AI Assistant activated')
        ->assertSet('aiAddonStatus', 'active')
        ->assertSet('aiAddonAutoRenew', true)
        ->assertSee('Current period ends')
        ->assertSee('Payment history');

    expect(app(AddonAccessService::class)->hasActiveAddon((int) $profile->user_id, 'ai'))->toBeTrue();
});

it('renders ai assistant management using the subscription section card pattern', function (): void {
    config(['ai-assistant.enabled' => true]);

    $admin = User::factory()->admin()->create();
    $profile = therapistDetailsAiTherapist();

    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSeeHtml('therapist-details__section-card therapist-details__section-card--subscription')
        ->assertSee('Auto-renew')
        ->assertDontSee('Payment history');
});

it('cancels ai assistant from admin therapist details without revoking current period access', function (): void {
    config(['ai-assistant.enabled' => true]);
    Carbon::setTestNow('2026-07-23 10:00:00');

    $admin = User::factory()->admin()->create();
    $profile = therapistDetailsAiTherapist();
    $catalog = AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    TherapistAddon::query()->create([
        'therapist_id' => $profile->user_id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
        'activated_by' => $profile->user_id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('cancelAiAssistantAddon')
        ->assertNotified('AI Assistant cancelled')
        ->assertSet('aiAddonAutoRenew', false);

    $addon = TherapistAddon::query()->where('therapist_id', $profile->user_id)->firstOrFail();

    expect($addon->auto_renew)->toBeFalse()
        ->and($addon->cancelled_at)->not->toBeNull()
        ->and(app(AddonAccessService::class)->hasActiveAddon((int) $profile->user_id, 'ai'))->toBeTrue();

    Carbon::setTestNow();
});

it('purchase action grants access before payment is marked paid', function (): void {
    Carbon::setTestNow('2026-07-23 10:00:00');

    $profile = therapistDetailsAiTherapist();
    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    app(PurchaseTherapistAddonAction::class)->execute(new PurchaseTherapistAddonData(
        therapistUserId: (int) $profile->user_id,
        therapistProfileId: (int) $profile->id,
        addonKey: 'ai',
        activatedByUserId: (int) $profile->user_id,
        markInitialPaymentPaid: false,
    ));

    $addon = TherapistAddon::query()->where('therapist_id', $profile->user_id)->firstOrFail();

    expect($addon->status)->toBe(AddonStatus::Active)
        ->and($addon->payments()->where('status', PaymentStatus::Pending)->exists())->toBeTrue()
        ->and(app(AddonAccessService::class)->hasActiveAddon((int) $profile->user_id, 'ai'))->toBeTrue();

    Carbon::setTestNow();
});

it('cancel action sets auto renew false and keeps active access until period end', function (): void {
    Carbon::setTestNow('2026-07-23 10:00:00');

    $profile = therapistDetailsAiTherapist();
    $catalog = AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    TherapistAddon::query()->create([
        'therapist_id' => $profile->user_id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
        'activated_by' => $profile->user_id,
    ]);

    app(CancelTherapistAddonAction::class)->execute(new CancelTherapistAddonData(
        therapistUserId: (int) $profile->user_id,
        addonKey: 'ai',
    ));

    $addon = TherapistAddon::query()->where('therapist_id', $profile->user_id)->firstOrFail();

    expect($addon->auto_renew)->toBeFalse()
        ->and($addon->cancelled_at)->not->toBeNull()
        ->and($addon->status)->toBe(AddonStatus::Active)
        ->and(app(AddonAccessService::class)->hasActiveAddon((int) $profile->user_id, 'ai'))->toBeTrue();

    Carbon::setTestNow();
});

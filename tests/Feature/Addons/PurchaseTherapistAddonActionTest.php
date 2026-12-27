<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Actions\PurchaseTherapistAddonAction;
use App\Domains\Subscriptions\Addons\DTO\PurchaseTherapistAddonData;
use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

function purchaseAddonData(TherapistProfile $profile): PurchaseTherapistAddonData
{
    return new PurchaseTherapistAddonData(
        therapistUserId: (int) $profile->user_id,
        therapistProfileId: (int) $profile->id,
        addonKey: 'sample',
        activatedByUserId: (int) $profile->user_id,
    );
}

beforeEach(function (): void {
    AddonCatalog::query()->updateOrCreate(['addon_key' => 'sample'], [
        'name' => 'Sample Add-on',
        'price' => 15.00,
        'is_active' => true,
    ]);
});

it('activates the add-on with one pending payment', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $addon = app(PurchaseTherapistAddonAction::class)->execute(purchaseAddonData($profile));

    expect($addon->status)->toBe(AddonStatus::Active)
        ->and($addon->payments()->count())->toBe(1)
        ->and($addon->payments()->sole()->status)->toBe(PaymentStatus::Pending);
});

it('refuses a second active add-on of the same kind after the dedup window', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    app(PurchaseTherapistAddonAction::class)->execute(purchaseAddonData($profile));
    // The 15 second dedup lock has expired; only the active add-on check stands in the way.
    Cache::flush();

    expect(fn () => app(PurchaseTherapistAddonAction::class)->execute(purchaseAddonData($profile)))
        ->toThrow(DomainException::class, 'You already have an active subscription for this add-on.');

    expect(TherapistAddon::query()->where('therapist_id', $user->id)->count())->toBe(1);
});

<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Policies\AddonCatalogPolicy;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function makeAddonUser(int $id, UserRole $role): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => $role,
    ]);

    return $user;
}

it('allows admin full access on AddonCatalogPolicy', function (): void {
    $admin = makeAddonUser(1, UserRole::Admin);
    $addon = new AddonCatalog;
    $addon->forceFill([
        'id' => 10,
        'name' => 'Storage Boost',
    ]);
    $policy = new AddonCatalogPolicy;

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->view($admin, $addon))->toBeTrue()
        ->and($policy->update($admin, $addon))->toBeTrue()
        ->and($policy->delete($admin, $addon))->toBeTrue();
});

it('denies non-admins access on AddonCatalogPolicy', function (): void {
    $physio = makeAddonUser(20, UserRole::Therapist);
    $patient = makeAddonUser(30, UserRole::Patient);
    $addon = new AddonCatalog;
    $policy = new AddonCatalogPolicy;

    expect($policy->viewAny($physio))->toBeFalse()
        ->and($policy->create($physio))->toBeFalse()
        ->and($policy->view($physio, $addon))->toBeFalse()
        ->and($policy->update($physio, $addon))->toBeFalse()
        ->and($policy->delete($physio, $addon))->toBeFalse();

    expect($policy->viewAny($patient))->toBeFalse()
        ->and($policy->create($patient))->toBeFalse()
        ->and($policy->view($patient, $addon))->toBeFalse()
        ->and($policy->update($patient, $addon))->toBeFalse()
        ->and($policy->delete($patient, $addon))->toBeFalse();
});

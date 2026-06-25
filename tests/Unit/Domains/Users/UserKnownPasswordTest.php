<?php

declare(strict_types=1);

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

it('reports no known password for unactivated token-path accounts', function (): void {
    $user = User::factory()->patient()->create([
        'password' => Hash::make('random-placeholder'),
        'portal_enabled_at' => now(),
        'account_claimed_at' => null,
    ]);

    AccountActivationToken::query()->create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', 'pending-token'),
        'expires_at' => now()->addDay(),
        'consumed_at' => null,
    ]);

    expect($user->hasKnownPassword())->toBeFalse();
});

it('reports known password after activation token is consumed', function (): void {
    $user = User::factory()->patient()->create([
        'account_claimed_at' => null,
    ]);

    AccountActivationToken::query()->create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', 'used-token'),
        'expires_at' => now()->addDay(),
        'consumed_at' => now(),
    ]);

    expect($user->hasKnownPassword())->toBeTrue();
});

it('reports known password for admin-provisioned accounts', function (): void {
    $user = User::factory()->therapist()->create([
        'portal_enabled_at' => now(),
        'account_claimed_at' => null,
    ]);

    expect($user->hasKnownPassword())->toBeTrue();
});

it('marks password as known after admin reset clears pending activation tokens', function (): void {
    $user = User::factory()->patient()->create([
        'portal_enabled_at' => now(),
        'account_claimed_at' => null,
    ]);

    AccountActivationToken::query()->create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', 'pending-token'),
        'expires_at' => now()->addDay(),
        'consumed_at' => null,
    ]);

    app(AdminResetUserPasswordAction::class)->execute($user, 'new-password-123');

    expect($user->fresh()->hasKnownPassword())->toBeTrue()
        ->and(AccountActivationToken::query()->where('user_id', $user->id)->whereNull('consumed_at')->exists())->toBeFalse();
});

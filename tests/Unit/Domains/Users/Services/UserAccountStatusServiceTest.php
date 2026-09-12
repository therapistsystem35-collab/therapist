<?php

declare(strict_types=1);

use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserAccountStatusService;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->service = app(IUserAccountStatusService::class);
});

it('resolves IUserAccountStatusService from container as UserAccountStatusService', function (): void {
    expect($this->service)->toBeInstanceOf(UserAccountStatusService::class);
});

describe('hasKnownPassword', function (): void {
    it('returns true when account has been claimed', function (): void {
        $user = new User([
            'account_claimed_at' => Carbon::now(),
        ]);

        expect($this->service->hasKnownPassword($user))->toBeTrue();
    });

    it('returns true when user was provisioned with admin password', function (): void {
        $user = new User([
            'id' => 101,
            'account_claimed_at' => null,
            'portal_enabled_at' => Carbon::now(),
        ]);

        // When wasProvisionedWithAdminPassword returns true, hasKnownPassword is true
        expect($this->service->wasProvisionedWithAdminPassword($user))->toBeTrue()
            ->and($this->service->hasKnownPassword($user))->toBeTrue();
    });
});

describe('wasProvisionedWithAdminPassword', function (): void {
    it('returns false when account has already been claimed', function (): void {
        $user = new User([
            'account_claimed_at' => Carbon::now(),
            'portal_enabled_at' => Carbon::now(),
        ]);

        expect($this->service->wasProvisionedWithAdminPassword($user))->toBeFalse();
    });

    it('returns false when portal is not enabled', function (): void {
        $user = new User([
            'account_claimed_at' => null,
            'portal_enabled_at' => null,
        ]);

        expect($this->service->wasProvisionedWithAdminPassword($user))->toBeFalse();
    });
});

describe('canReceiveActivationResend', function (): void {
    it('returns false if account has already been claimed', function (): void {
        $user = new User([
            'account_claimed_at' => Carbon::now(),
        ]);

        expect($this->service->canReceiveActivationResend($user))->toBeFalse();
    });
});

describe('canRequestPasswordReset', function (): void {
    it('always allows admin to request password reset', function (): void {
        $admin = new User([
            'role' => UserRole::Admin,
            'account_claimed_at' => null,
            'portal_enabled_at' => null,
        ]);

        expect($this->service->canRequestPasswordReset($admin))->toBeTrue();
    });

    it('allows claimed accounts to request password reset', function (): void {
        $user = new User([
            'role' => UserRole::Patient,
            'account_claimed_at' => Carbon::now(),
        ]);

        expect($this->service->canRequestPasswordReset($user))->toBeTrue();
    });

    it('disallows unclaimed therapists without admin password provisioning', function (): void {
        $therapist = new User([
            'id' => 999999,
            'role' => UserRole::Therapist,
            'account_claimed_at' => null,
            'portal_enabled_at' => null,
        ]);

        expect($this->service->canRequestPasswordReset($therapist))->toBeFalse();
    });
});

<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Users\Models\User;

function maintenanceServiceWith(bool $enabled): MaintenanceModeService
{
    $repository = new class($enabled) implements IMaintenanceModeRepository
    {
        public function __construct(private readonly bool $enabled) {}

        public function isEnabled(): bool
        {
            return $this->enabled;
        }

        public function forget(): void {}
    };

    return new MaintenanceModeService($repository);
}

it('allows every user and request while maintenance is off', function (): void {
    $service = maintenanceServiceWith(false);
    $therapist = User::factory()->therapist()->create();

    expect($service->allowsUser($therapist))->toBeTrue()
        ->and($service->allowsUser(null))->toBeTrue()
        ->and($service->allowsRequest('filament.physio.pages.dashboard', 'physio-dashboard', $therapist))->toBeTrue()
        ->and($service->allowsRequest(null, 'activate/x', null))->toBeTrue();
});

it('allows only active, not deleted admins while maintenance is on', function (): void {
    $service = maintenanceServiceWith(true);

    $admin = User::factory()->admin()->create();
    $inactiveAdmin = User::factory()->admin()->create(['is_active' => false]);
    $deletedAdmin = User::factory()->admin()->create();
    $deletedAdmin->delete();

    expect($service->allowsUser($admin))->toBeTrue()
        ->and($service->allowsUser($inactiveAdmin))->toBeFalse()
        ->and($service->allowsUser($deletedAdmin))->toBeFalse()
        ->and($service->allowsUser(User::factory()->therapist()->create()))->toBeFalse()
        ->and($service->allowsUser(User::factory()->patient()->create()))->toBeFalse()
        ->and($service->allowsUser(null))->toBeFalse();
});

it('decides shared endpoints by role, never by path', function (): void {
    $service = maintenanceServiceWith(true);

    expect($service->allowsRequest('default.livewire.update', 'livewire/update', User::factory()->admin()->create()))->toBeTrue()
        ->and($service->allowsRequest('default.livewire.update', 'livewire/update', User::factory()->therapist()->create()))->toBeFalse()
        ->and($service->allowsRequest('filament.admin.pages.settings', 'admin-dashboard/settings', User::factory()->therapist()->create()))->toBeFalse();
});

it('keeps allowlisted routes and paths open for anyone while maintenance is on', function (?string $routeName, string $path): void {
    expect(maintenanceServiceWith(true)->allowsRequest($routeName, $path, null))->toBeTrue();
})->with([
    'login' => ['login', 'login'],
    'login submit' => ['login.store', 'login'],
    'logout' => ['logout', 'logout'],
    '2fa challenge' => ['two-factor.login.store', 'two-factor-challenge'],
    'password otp' => ['password.otp.verify', 'verify-reset-otp'],
    'whish callback' => ['whish.callback.success', 'whish/callback/success'],
    'meta webhook' => ['webhooks.meta-whatsapp.receive', 'webhooks/meta/whatsapp'],
    'public blog' => ['blog.show', 'en/blog/some-post'],
    'waiting list' => ['waiting-list.store', 'waiting-list'],
    'health' => [null, 'up'],
    'root redirect' => [null, '/'],
]);

it('blocks token links and private routes for guests while maintenance is on', function (?string $routeName, string $path): void {
    expect(maintenanceServiceWith(true)->allowsRequest($routeName, $path, null))->toBeFalse();
})->with([
    'activation' => ['activate.show', 'activate/token'],
    'exercise share' => ['exercise-share.show', 'e/token'],
    'blog preview' => ['blog.preview', 'blog-preview/1'],
    'livewire' => ['default.livewire.update', 'livewire/update'],
]);

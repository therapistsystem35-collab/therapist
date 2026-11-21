<?php

declare(strict_types=1);

namespace App\Domains\Settings\Services;

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

/**
 * The single decision for maintenance mode. While it is on, only active, not deleted
 * admins use TheraLink; everything else gets the maintenance page except the routes and
 * paths in config/maintenance.php.
 */
final class MaintenanceModeService
{
    public const string BLOCKED_MESSAGE = 'TheraLink is under maintenance. Please try again later.';

    public function __construct(
        private readonly IMaintenanceModeRepository $repository,
    ) {}

    public function isOn(): bool
    {
        return $this->repository->isEnabled();
    }

    /** True when this user may sign in and use the app. Always true while maintenance is off. */
    public function allowsUser(?User $user): bool
    {
        if (! $this->isOn()) {
            return true;
        }

        return self::isMaintenanceAdmin($user);
    }

    public function allowsRequest(?string $routeName, string $path, ?User $user): bool
    {
        if (! $this->isOn()) {
            return true;
        }

        if (self::isMaintenanceAdmin($user)) {
            return true;
        }

        return $this->isOpenRoute($routeName) || $this->isOpenPath($path);
    }

    public function blockedMessage(): string
    {
        return self::BLOCKED_MESSAGE;
    }

    private static function isMaintenanceAdmin(?User $user): bool
    {
        return $user !== null
            && $user->isAdmin()
            && (bool) $user->is_active
            && ! $user->trashed();
    }

    private function isOpenRoute(?string $routeName): bool
    {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        /** @var list<string> $patterns */
        $patterns = config('maintenance.open_routes', []);

        return Str::is($patterns, $routeName);
    }

    private function isOpenPath(string $path): bool
    {
        /** @var list<string> $patterns */
        $patterns = config('maintenance.open_paths', []);

        return Str::is($patterns, trim($path, '/') === '' ? '/' : trim($path, '/'));
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Seeds\Actions\RunCatalogSeederAction;
use App\Core\Seeds\Enums\CatalogSeederKey;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

final class Seeds extends Page
{
    use NotifiesWithFilament;

    private const int RATE_LIMIT_MAX = 10;

    private const int RATE_LIMIT_DECAY_SECONDS = 60;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Seeds';

    protected static ?string $title = 'Seeds';

    protected static ?string $slug = 'seeds';

    protected static ?int $navigationSort = 36;

    protected string $view = 'filament.admin.pages.seeds';

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/seeds', navigate: false);

            return;
        }

        $this->authorize('runCatalogSeeder');
    }

    /**
     * @return list<array{key: string, label: string, description: string, confirm_title: string, confirm_body: string, button_label: string}>
     */
    public function getCatalogProperty(): array
    {
        return CatalogSeederKey::catalog();
    }

    public function runCatalogSeeder(string $key, RunCatalogSeederAction $action): void
    {
        $this->authorize('runCatalogSeeder');

        $catalogKey = CatalogSeederKey::tryFrom($key);
        if ($catalogKey === null) {
            throw ValidationException::withMessages([
                'key' => 'Unknown catalog seeder.',
            ]);
        }

        $adminId = (int) Auth::id();
        $rateKey = 'admin-catalog-seeder:'.$adminId;

        if (! RateLimiter::attempt($rateKey, self::RATE_LIMIT_MAX, static fn (): true => true, self::RATE_LIMIT_DECAY_SECONDS)) {
            $this->notifyError('Too many seed runs. Please wait a minute and try again.');

            return;
        }

        try {
            $action->execute($catalogKey, $adminId);
            $this->notifySuccess($catalogKey->label().' seeded successfully.');
        } catch (Throwable $e) {
            $this->notifyAndReportError(
                'Could not run '.$catalogKey->label().'. Check logs and try again.',
                $e,
            );
        }
    }
}

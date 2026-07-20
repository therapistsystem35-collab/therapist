<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Sidebar entry that opens the private LogBull UI (via fly proxy / Compose).
 * Visible whenever LOGBULL_PROJECT_ID is set — local and Fly.
 * Opens LOGBULL_UI_URL when set; otherwise http://127.0.0.1:4005/ (run fly proxy first on Fly).
 * No business logic — URL comes from config.
 */
class LogsAccess extends Page
{
    protected static ?string $slug = 'logs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected string $view = 'filament.admin.pages.logs-access';

    protected static ?string $navigationLabel = 'Logs';

    protected static ?string $title = 'Logs';

    protected static ?int $navigationSort = 32;

    public static function isUiAvailable(): bool
    {
        return filled(config('logging.channels.logbull.project_id'));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::isUiAvailable();
    }

    public static function canAccess(): bool
    {
        return static::isUiAvailable();
    }

    public static function getLogBullUiUrl(): string
    {
        abort_unless(static::isUiAvailable(), 404);

        $url = config('logging.channels.logbull.ui_url');

        if (! filled($url)) {
            $url = 'http://127.0.0.1:4005';
        }

        return rtrim((string) $url, '/').'/';
    }

    public static function getNavigationUrl(): string
    {
        return static::getLogBullUiUrl();
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn (): bool => false)
                ->sort(static::getNavigationSort())
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->url(static::getNavigationUrl())
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        abort_unless(static::isUiAvailable(), 404);

        $this->redirect(static::getLogBullUiUrl(), navigate: false);
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }
}

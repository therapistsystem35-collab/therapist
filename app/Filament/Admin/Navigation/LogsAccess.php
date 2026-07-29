<?php

declare(strict_types=1);

namespace App\Filament\Admin\Navigation;

use Filament\Navigation\NavigationItem;

/**
 * Admin links for the private LogBull UI (via fly proxy / Compose).
 *
 * Visible whenever LOGBULL_PROJECT_ID is set. LOGBULL_UI_URL is used when
 * configured; otherwise the browser target is the local proxy URL.
 */
final class LogsAccess
{
    public static function isUiAvailable(): bool
    {
        return filled(config('logging.channels.logbull.project_id'));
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

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make('Check logs')
                ->group('System')
                ->icon('heroicon-o-document-text')
                ->isActiveWhen(fn (): bool => false)
                ->sort(32)
                ->visible(fn (): bool => static::isUiAvailable())
                ->url(fn (): string => static::getLogBullUiUrl(), shouldOpenInNewTab: true)
                ->extraAttributes(['rel' => 'noopener noreferrer']),
        ];
    }
}

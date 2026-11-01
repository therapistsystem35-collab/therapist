<?php

declare(strict_types=1);

namespace App\Core\Filament;

use App\Core\Filament\DTO\PanelSearchPageData;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use App\Filament\Patient\Pages\Profile;
use App\Filament\Physio\Pages\Settings;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything the React shells (migration Phase 1.6) need that the Filament shell-open views compute today
 * (resources/views/filament/{admin,physio,patient}/laralcn/shell-open.blade.php):
 * user, panel URLs, brand assets, the navigation (same groups, items, icons, visibility and active rules)
 * and the page-search index.
 *
 * Reads Filament's own navigation for the panel, so the sidebar keeps following each page's
 * shouldRegisterNavigation() / canAccess() rules until the Filament panels are removed (Phase 7).
 */
final class SpaShellBuilder
{
    /** Filament panel label used as the breadcrumb fallback when a page has no title. */
    private const array PANEL_LABELS = ['admin' => 'Admin', 'physio' => 'Physio', 'patient' => 'Patient'];

    /** sidebar-header arguments per panel (shell-open views). */
    private const array BRAND_ASSETS = [
        'admin' => [
            'logo' => 'Images/Logo-dashboards.webp',
            'logo_light' => null,
            'icon' => 'Images/icon.png',
            'icon_light' => null,
        ],
        'physio' => [
            'logo' => 'Images/white-logo-dashbaord.png',
            'logo_light' => 'Images/Logo-dashboards.webp',
            'icon' => 'Images/white icon.png',
            'icon_light' => 'Images/black icon.png',
        ],
        'patient' => [
            'logo' => 'Images/white-logo-dashbaord.png',
            'logo_light' => 'Images/Logo-dashboards.webp',
            'icon' => 'Images/white icon.png',
            'icon_light' => 'Images/black icon.png',
        ],
    ];

    public function __construct(
        private readonly PanelNavigationSearchIndexBuilder $searchIndexBuilder,
        private readonly NotificationService $notifications,
        private readonly ContactSubmissionAdminService $contactSubmissions,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $navigation
     */
    private function hasBadge(array $navigation, string $badge): bool
    {
        foreach ($navigation as $group) {
            foreach ($group['items'] as $item) {
                if ($item['badge'] === $badge) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(string $panelId, User $user): array
    {
        $panel = Filament::getPanel($panelId);
        Filament::setCurrentPanel($panel);

        $activePatterns = $this->activePathPatterns($panel);
        $dashboardPath = $this->path($panel->getUrl());

        return [
            'panel' => $panelId,
            'panel_label' => self::PANEL_LABELS[$panelId],
            'user' => [
                'name' => filament()->getUserName($user),
                'email' => (string) ($user->email ?? ''),
                'avatar_url' => filament()->getUserAvatarUrl($user),
            ],
            'urls' => [
                'dashboard' => $dashboardPath,
                'logout' => $this->path(filament()->getLogoutUrl()),
                'settings' => $this->settingsPath($panelId, $user),
            ],
            'brand' => $this->brand($panelId),
            'navigation' => $navigation = $this->navigation($panelId, $activePatterns, $dashboardPath),
            // Initial badge values (the Livewire badges mount with them); the SPA then keeps them fresh.
            'badges' => [
                'notifications' => $this->hasBadge($navigation, 'notifications')
                    ? $this->notifications->unreadCount((int) $user->id)
                    : null,
                'contact_submissions' => $this->hasBadge($navigation, 'contact-submissions')
                    ? $this->contactSubmissions->getUnviewedCount()
                    : null,
            ],
            'search' => array_map(
                fn (PanelSearchPageData $page): array => [
                    'label' => $page->label,
                    'url' => $this->path($page->url),
                    'group' => $page->group,
                    'icon' => $page->icon,
                ],
                $this->searchIndexBuilder->build(),
            ),
        ];
    }

    /**
     * @param  array<string, list<string>>  $activePatterns  page URL path => active path globs
     * @return list<array<string, mixed>>
     */
    private function navigation(string $panelId, array $activePatterns, string $dashboardPath): array
    {
        $groups = [];

        /** @var NavigationGroup $group */
        foreach (Filament::getNavigation() as $group) {
            $label = $group->getLabel();
            $label = filled($label) ? (string) $label : null;
            $items = [];

            /** @var NavigationItem $item */
            foreach ($group->getItems() as $item) {
                if ($item->isHidden()) {
                    continue;
                }

                $ghost = ($item->getExtraAttributes()['data-nav-ghost'] ?? null) === 'upgrading';
                $url = $item->getUrl();

                if ($url === null && ! $ghost) {
                    continue;
                }

                $path = $url !== null ? $this->path($url) : null;
                $trimmed = trim((string) $path, '/');
                $active = $path !== null ? ($activePatterns[$path] ?? [$path]) : [];

                // Patient shell: Home stays active on therapist/* and case/* (shell-open isActiveWhen override).
                if ($panelId === 'patient' && $path === $dashboardPath) {
                    $active = [...$active, '/patient-dashboard/therapist/*', '/patient-dashboard/case/*'];
                }

                $items[] = [
                    'label' => (string) $item->getLabel(),
                    'url' => $path,
                    'icon_svg' => $this->iconSvg($item->getIcon()),
                    'new_tab' => $item->shouldOpenUrlInNewTab(),
                    'ghost' => $ghost,
                    'badge' => match (true) {
                        $trimmed === 'notifications' || str_ends_with($trimmed, '/notifications') => 'notifications',
                        $trimmed === 'contact-submissions' || str_ends_with($trimmed, '/contact-submissions') => 'contact-submissions',
                        default => null,
                    },
                    'active_paths' => array_values(array_unique($active)),
                ];
            }

            $collapsible = $label !== null && $group->isCollapsible();

            $groups[] = [
                'label' => $label,
                'collapsible' => $collapsible,
                'collapsed' => $group->isCollapsed(),
                'persist_key' => $collapsible ? 'laralcn.navGroup.'.$panelId.'.'.md5($label) : null,
                'items' => $items,
            ];
        }

        return $groups;
    }

    /**
     * Filament marks an item active when the current route name matches its page's
     * getNavigationItemActiveRoutePattern() (default: the page route). Turn those route-name patterns into
     * URL path globs so the SPA can match location.pathname the same way.
     *
     * @return array<string, list<string>>
     */
    private function activePathPatterns(Panel $panel): array
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => is_string($route->getName()) && in_array('GET', $route->methods(), true));

        $map = [];

        foreach ([...$panel->getPages(), ...$panel->getResources()] as $class) {
            try {
                $url = $class::getUrl(panel: $panel->getId());
                $pattern = $class::getNavigationItemActiveRoutePattern();
            } catch (Throwable) {
                continue; // pages that need URL parameters are never top-level nav items
            }

            $globs = [];

            foreach ((array) $pattern as $routePattern) {
                foreach ($routes as $route) {
                    if (Str::is($routePattern, (string) $route->getName())) {
                        $globs[] = '/'.trim((string) preg_replace('/\{[^}]+\}/', '*', $route->uri()), '/');
                    }
                }
            }

            $map[$this->path($url)] = $globs !== [] ? array_values(array_unique($globs)) : [$this->path($url)];
        }

        return $map;
    }

    private function settingsPath(string $panelId, User $user): ?string
    {
        return match ($panelId) {
            'admin' => $this->path(SystemSettings::getUrl(panel: 'admin')),
            'patient' => $this->path(Profile::getUrl(panel: 'patient')),
            // physio shell-open: only when the account can open Settings (active, or locked out → renew).
            'physio' => $user->isPhysioTherapist()
                && (bool) $user->is_active
                && (TherapistSubscriptionGuard::canUsePanelFeatures($user) || TherapistSubscriptionGuard::isLockedOut($user))
                    ? $this->path(Settings::getUrl(['section' => 'account'], panel: 'physio'))
                    : null,
            default => null,
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function brand(string $panelId): array
    {
        return array_map(
            fn (?string $asset): ?string => $asset === null ? null : $this->versionedAsset($asset),
            self::BRAND_ASSETS[$panelId],
        );
    }

    /** Same cache-busting as sidebar-brand-button.blade.php (asset + ?v=filemtime), as a root-relative path. */
    private function versionedAsset(string $asset): string
    {
        $file = public_path($asset);

        return $this->path(asset($asset)).(is_file($file) ? '?v='.filemtime($file) : '');
    }

    /**
     * <x-filament::icon :icon="…" /> output (svg.fi-icon.fi-size-md), so the SPA renders the same icon markup.
     */
    private function iconSvg(string|BackedEnum|Htmlable|null $icon): ?string
    {
        if ($icon === null) {
            return null;
        }

        if ($icon instanceof Htmlable) {
            return $icon->toHtml();
        }

        return trim(Blade::render('<x-filament::icon :icon="$icon" />', ['icon' => $icon]));
    }

    /** Absolute app URL → root-relative path (+ query), so the SPA never hard-codes the host. */
    private function path(string $url): string
    {
        $parts = parse_url($url);
        $path = '/'.ltrim((string) ($parts['path'] ?? ''), '/');

        return isset($parts['query']) ? $path.'?'.$parts['query'] : $path;
    }
}

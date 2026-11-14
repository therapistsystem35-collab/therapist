{{--
  Opens LaralCN sidebar-01 shell (provider + sidebar + inset header + body).
  Closed in shell-close. Wrappers that span Filament's body slot MUST be raw HTML —
  Blade <x-*> components cannot open in one renderHook and close in another.
--}}
@php
    use Filament\Facades\Filament;
    use App\Core\Filament\PanelNavigationSearchIndexBuilder;
    use App\Filament\Physio\Pages\Appointments;
    use App\Filament\Physio\Pages\Settings;
    use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
    use App\Domains\Users\Models\User;

    // Appointments: calendar-focused — hide shell header only (sidebar stays).
    // Template builder: fullscreen designer — header skipped here; sidebar/mobile
    // nav hidden via CSS :has(.template-builder-page) so @persist sidebar survives navigate.
    $isImmersivePage = request()->routeIs(
        'filament.physio.pages.appointments',
        'filament.physio.pages.templates.create',
    );

    $user = filament()->auth()->user();
    $userName = $user ? filament()->getUserName($user) : 'Therapist';
    $userEmail = $user?->email ?? '';
    $userAvatarUrl = $user ? filament()->getUserAvatarUrl($user) : null;
    $logoutUrl = filament()->getLogoutUrl();
    $dashboardUrl = filament()->getUrl();
    $navGroups = Filament::getNavigation();
    $panelId = filament()->getId() ?? 'physio';
    $searchPages = app(PanelNavigationSearchIndexBuilder::class)->build();

    $settingsUrl = Settings::getUrl(['section' => 'account'], panel: 'physio');
    $canOpenSettings = $user instanceof User
        && $user->isPhysioTherapist()
        && (bool) $user->is_active
        && (
            TherapistSubscriptionGuard::canUsePanelFeatures($user)
            || TherapistSubscriptionGuard::isLockedOut($user)
        );

    $livewire = \Livewire\Livewire::current();
    $routeController = request()->route()?->getControllerClass();
    // LAYOUT_START usually runs before the full-page component mounts (current() is
    // null). Under Livewire Feature tests, current() can still be a leftover page
    // from an earlier Livewire::test() — never call patient-resolving methods on it
    // unless it matches this request's page class.
    $filamentCrumbs = [];
    if (
        is_object($livewire)
        && is_string($routeController)
        && $livewire instanceof $routeController
        && method_exists($livewire, 'getBreadcrumbs')
    ) {
        $raw = $livewire->getBreadcrumbs();
        if (is_array($raw)) {
            $filamentCrumbs = $raw;
        }
    }

    $breadcrumbItems = [];
    foreach ($filamentCrumbs as $url => $label) {
        $href = is_string($url) && $url !== '' ? $url : null;
        $breadcrumbItems[] = [
            'url' => $href,
            'label' => (string) $label,
        ];
    }
    if ($breadcrumbItems === []) {
        $pageTitle = null;
        if (
            is_object($livewire)
            && is_string($routeController)
            && $livewire instanceof $routeController
            && method_exists($livewire, 'getTitle')
        ) {
            $pageTitle = $livewire->getTitle();
            if (is_object($pageTitle) && method_exists($pageTitle, 'toHtml')) {
                $pageTitle = strip_tags($pageTitle->toHtml());
            }
            $pageTitle = is_string($pageTitle) ? trim($pageTitle) : null;
        }
        $breadcrumbItems[] = [
            'url' => null,
            'label' => filled($pageTitle) ? $pageTitle : 'Physio',
        ];
    }

    $sidebarOpen = true;
    if (isset($_COOKIE['sidebar_state'])) {
        $sidebarOpen = $_COOKIE['sidebar_state'] !== 'false';
    }

    $allowedThemes = ['colored', 'white', 'dark'];
    $panelTheme = strtolower(trim((string) ($user?->therapistProfile?->panel_theme ?? 'colored')));
    $panelTheme = in_array($panelTheme, $allowedThemes, true) ? $panelTheme : 'colored';
@endphp

<div class="physio-laralcn-shell" data-physio-laralcn-shell data-theme="{{ $panelTheme }}">
    <div
        class="physio-laralcn-shell__provider group/sidebar-wrapper flex w-full"
        style="--sidebar-width: 16rem; --sidebar-width-icon: 3rem; --sidebar-width-mobile: 18rem;"
    >
        {{-- Persist sidebar chrome across SPA navigations. Alpine state lives in
             Alpine.store('physioSidebar') so remorphing the inset/header cannot
             re-init open/collapsed and flash the rail. --}}
        @persist('physio-laralcn-sidebar')
            <div class="physio-laralcn-sidebar-scope" x-data="theralinkPhysioSidebarScope()">
                <x-laralcn.sidebar side="left" collapsible="icon" :open="$sidebarOpen">
                    @include('filament.shared.laralcn.sidebar-header', [
                        'dashboardUrl' => $dashboardUrl,
                        'panelLabel' => 'Physio',
                        'logoAsset' => 'Images/white-logo-dashbaord.png',
                        'lightThemeLogoAsset' => 'Images/Logo-dashboards.webp',
                        'iconAsset' => 'Images/white icon.png',
                        'lightThemeIconAsset' => 'Images/black icon.png',
                    ])

                    <x-laralcn.sidebar.content>
                        @include('filament.shared.laralcn.sidebar-nav-groups', [
                            'navGroups' => $navGroups,
                            'panelId' => $panelId,
                        ])
                    </x-laralcn.sidebar.content>

                    <div class="physio-brief-usage-slot">
                        @livewire(\App\Filament\Physio\Livewire\CaseAgentBriefUsageMeter::class, key('physio-brief-usage-meter'))
                    </div>

                    @include('filament.shared.laralcn.sidebar-account-footer', [
                        'userName' => $userName,
                        'userEmail' => $userEmail,
                        'userAvatarUrl' => $userAvatarUrl,
                        'logoutUrl' => $logoutUrl,
                        'settingsUrl' => $canOpenSettings ? $settingsUrl : null,
                    ])

                    <x-laralcn.sidebar.rail />
                </x-laralcn.sidebar>

                @include('filament.physio.laralcn.mobile-nav')
                @include('filament.physio.laralcn.plan-lock-dialog')
            </div>
        @endpersist

        <div
            class="physio-laralcn-shell__inset relative flex flex-1 flex-col min-w-0"
            x-data="theralinkPhysioSidebarScope()"
            @if (request()->is('physio-dashboard/patients', 'physio-dashboard/patients/*'))
                data-physio-patient-flow
            @endif
        >
            @unless ($isImmersivePage)
            <header class="physio-laralcn-shell__header shrink-0 border-b border-border">
                <div class="physio-laralcn-shell__header-start">
                    <x-laralcn.sidebar.trigger class="laralcn-shell-header-trigger -ml-1" />
                    <x-laralcn.separator orientation="vertical" class="laralcn-shell-header-separator mr-1 h-4" />

                    <x-laralcn.breadcrumb class="min-w-0">
                        <x-laralcn.breadcrumb.list>
                            @foreach ($breadcrumbItems as $index => $crumb)
                                @if ($index > 0)
                                    <x-laralcn.breadcrumb.separator class="physio-laralcn-shell__breadcrumb-collapsible" />
                                @endif
                                <x-laralcn.breadcrumb.item @class(['physio-laralcn-shell__breadcrumb-collapsible' => $index < count($breadcrumbItems) - 1])>
                                    @if (! empty($crumb['url']))
                                        <x-laralcn.breadcrumb.link href="{{ $crumb['url'] }}">
                                            {{ $crumb['label'] }}
                                        </x-laralcn.breadcrumb.link>
                                    @else
                                        <x-laralcn.breadcrumb.page>{{ $crumb['label'] }}</x-laralcn.breadcrumb.page>
                                    @endif
                                </x-laralcn.breadcrumb.item>
                            @endforeach
                        </x-laralcn.breadcrumb.list>
                    </x-laralcn.breadcrumb>
                </div>

                @include('filament.shared.panel-page-search', [
                    'pages' => $searchPages,
                    'panelId' => $panelId,
                    'recentPatientsUrl' => route('physio.api.recent-patients'),
                ])

                <div class="physio-laralcn-shell__header-end">
                    <button
                        type="button"
                        class="physio-daily-briefing-trigger"
                        aria-label="Daily briefing"
                        title="Daily briefing"
                        x-on:click="window.Livewire && window.Livewire.dispatch('open-daily-briefing')"
                    >
                        <x-heroicon-o-sparkles class="size-4" />
                    </button>

                    @livewire(\App\Livewire\PhysioThemeSelector::class, key('physio-theme-selector'))

                    <div class="physio-laralcn-shell__header-account">
                        <x-laralcn.dropdown-menu align="end">
                            <x-slot:trigger>
                                <button
                                    type="button"
                                    class="physio-laralcn-shell__header-avatar-btn"
                                    aria-label="Account menu"
                                >
                                    <x-laralcn.avatar
                                        class="physio-laralcn-shell__header-avatar size-8"
                                        src="{{ $userAvatarUrl }}"
                                        alt="{{ $userName }}"
                                        fallback="{{ strtoupper(mb_substr($userName, 0, 1)) }}"
                                        fallback-class="physio-theme-avatar-fallback"
                                    />
                                </button>
                            </x-slot:trigger>
                            <form method="POST" action="{{ $logoutUrl }}" class="w-full">
                                @csrf
                                <button
                                    type="submit"
                                    class="flex w-full items-center gap-2 whitespace-nowrap rounded-sm px-3 py-2 text-sm hover:bg-accent hover:text-accent-foreground"
                                >
                                    Sign out
                                </button>
                            </form>
                        </x-laralcn.dropdown-menu>
                    </div>
                </div>
            </header>
            @endunless

            <div class="physio-laralcn-shell__body flex flex-1 flex-col min-h-0">

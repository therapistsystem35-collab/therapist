{{--
  Opens LaralCN sidebar-01 shell for Patient (provider + sidebar + inset header + body).
  Closed in shell-close. Wrappers that span Filament's layout MUST be raw HTML —
  Blade <x-*> components cannot open in one renderHook and close in another.
--}}
@php
    use Filament\Facades\Filament;
    use App\Filament\Patient\Pages\Profile;

    $user = filament()->auth()->user();
    $userName = $user ? filament()->getUserName($user) : 'Patient';
    $userEmail = $user?->email ?? '';
    $userAvatarUrl = $user ? filament()->getUserAvatarUrl($user) : null;
    $logoutUrl = filament()->getLogoutUrl();
    $dashboardUrl = filament()->getUrl();
    $navGroups = Filament::getNavigation();
    $panelId = filament()->getId() ?? 'patient';
    $settingsUrl = Profile::getUrl(panel: 'patient');
    // Keep the care navigation selected while viewing its nested pages.
    if (request()->is('patient-dashboard/therapist/*', 'patient-dashboard/case/*')) {
        foreach ($navGroups as $group) {
            foreach ($group->getItems() as $item) {
                if (rtrim((string) $item->getUrl(), '/') === rtrim($dashboardUrl, '/')) {
                    $item->isActiveWhen(fn (): bool => true);
                }
            }
        }
    }

    $livewire = \Livewire\Livewire::current();
    $routeController = request()->route()?->getControllerClass();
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
            'label' => filled($pageTitle) ? $pageTitle : 'Patient',
        ];
    }

    $sidebarOpen = true;
    if (isset($_COOKIE['patient_sidebar_state'])) {
        $sidebarOpen = $_COOKIE['patient_sidebar_state'] !== 'false';
    }

    $allowedThemes = ['colored', 'white', 'dark'];
    $panelTheme = strtolower(trim((string) ($user?->patient?->panel_theme ?? 'colored')));
    $panelTheme = in_array($panelTheme, $allowedThemes, true) ? $panelTheme : 'colored';
@endphp

<div class="patient-laralcn-shell" data-patient-laralcn-shell data-theme="{{ $panelTheme }}">
    <div
        class="patient-laralcn-shell__provider group/sidebar-wrapper flex min-h-svh w-full"
        style="--sidebar-width: 15rem; --sidebar-width-icon: 3rem; --sidebar-width-mobile: 18rem;"
        x-cloak
        x-data="{
            @include('filament.shared.laralcn.sidebar-provider-data', [
                'cookieName' => 'patient_sidebar_state',
                'sidebarOpen' => $sidebarOpen,
            ])
        }"
    >
        <x-laralcn.sidebar side="left" collapsible="icon" :open="$sidebarOpen">
            @include('filament.shared.laralcn.sidebar-header', [
                'dashboardUrl' => $dashboardUrl,
                'panelLabel' => 'Patient',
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

            @include('filament.shared.laralcn.sidebar-account-footer', [
                'userName' => $userName,
                'userEmail' => $userEmail,
                'userAvatarUrl' => $userAvatarUrl,
                'logoutUrl' => $logoutUrl,
                'settingsUrl' => $settingsUrl,
            ])

            <x-laralcn.sidebar.rail />
        </x-laralcn.sidebar>

        <div class="patient-laralcn-shell__inset relative flex min-h-svh flex-1 flex-col bg-background min-w-0">
            <header class="patient-laralcn-shell__header relative flex shrink-0 items-center gap-2 border-b border-border">
                <div class="flex min-w-0 flex-1 items-center gap-2 pr-2">
                    <x-laralcn.sidebar.trigger class="laralcn-shell-header-trigger -ml-1" />
                    <x-laralcn.separator orientation="vertical" class="laralcn-shell-header-separator mr-1 h-4" />

                    <a href="{{ $dashboardUrl }}" class="pt-mobile-brand">TheraLink <span>Your treatment portal</span></a>
                    <x-laralcn.breadcrumb class="pt-header-breadcrumb min-w-0">
                        <x-laralcn.breadcrumb.list>
                            @foreach ($breadcrumbItems as $index => $crumb)
                                @if ($index > 0)
                                    <x-laralcn.breadcrumb.separator class="patient-laralcn-shell__breadcrumb-collapsible" />
                                @endif
                                <x-laralcn.breadcrumb.item @class(['patient-laralcn-shell__breadcrumb-collapsible' => $index < count($breadcrumbItems) - 1])>
                                    @if (! empty($crumb['url']))
                                        <x-laralcn.breadcrumb.link href="{{ $crumb['url'] }}">
                                            {{ $crumb['label'] === 'Patient' ? 'Your treatment' : $crumb['label'] }}
                                        </x-laralcn.breadcrumb.link>
                                    @else
                                        <x-laralcn.breadcrumb.page>{{ $crumb['label'] === 'Patient' ? 'Your treatment' : $crumb['label'] }}</x-laralcn.breadcrumb.page>
                                    @endif
                                </x-laralcn.breadcrumb.item>
                            @endforeach
                        </x-laralcn.breadcrumb.list>
                    </x-laralcn.breadcrumb>
                </div>

                <div class="patient-laralcn-shell__header-end">

                    <div class="patient-laralcn-shell__header-account">
                        <x-laralcn.dropdown-menu align="end">
                            <x-slot:trigger>
                                <button
                                    type="button"
                                    class="inline-flex size-8 shrink-0 items-center justify-center rounded-full outline-none ring-offset-background transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring"
                                    aria-label="Account menu"
                                >
                                    <x-laralcn.avatar
                                        class="size-8"
                                        src="{{ $userAvatarUrl }}"
                                        alt="{{ $userName }}"
                                        fallback="{{ strtoupper(mb_substr($userName, 0, 1)) }}"
                                    />
                                </button>
                            </x-slot:trigger>
                            <a href="{{ $settingsUrl }}" class="pt-account-link" role="menuitem">Profile &amp; appearance</a>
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

            @include('filament.patient.laralcn.mobile-nav')

            <div class="patient-laralcn-shell__body flex flex-1 flex-col min-h-0">

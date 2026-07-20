{{--
  Opens LaralCN sidebar-01 shell (provider + sidebar + inset header + body).
  Closed in shell-close. Wrappers that span Filament's body slot MUST be raw HTML —
  Blade <x-*> components cannot open in one renderHook and close in another.
--}}
@php
    use Filament\Facades\Filament;
    use Filament\Navigation\NavigationItem;
    use App\Core\Filament\PanelNavigationSearchIndexBuilder;
    use App\Filament\Physio\Pages\Settings;
    use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
    use App\Domains\Users\Models\User;

    $user = filament()->auth()->user();
    $userName = $user ? filament()->getUserName($user) : 'Therapist';
    $userEmail = $user?->email ?? '';
    $userAvatarUrl = $user ? filament()->getUserAvatarUrl($user) : null;
    $logoutUrl = filament()->getLogoutUrl();
    $brandLogo = filament()->getBrandLogo();
    $dashboardUrl = filament()->getUrl();
    $navGroups = Filament::getNavigation();
    $panelId = filament()->getId() ?? 'physio';
    $searchPages = app(PanelNavigationSearchIndexBuilder::class)->build();

    $settingsUrl = Settings::getUrl(['section' => 'account'], panel: 'physio');
    $canOpenSettings = $user instanceof User
        && TherapistSubscriptionGuard::canUsePanelFeatures($user);

    $livewire = \Livewire\Livewire::current();
    $filamentCrumbs = [];
    if (is_object($livewire) && method_exists($livewire, 'getBreadcrumbs')) {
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
        if (is_object($livewire) && method_exists($livewire, 'getTitle')) {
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
@endphp

<div class="physio-laralcn-shell" data-physio-laralcn-shell>
    <div
        class="physio-laralcn-shell__provider group/sidebar-wrapper flex min-h-svh w-full"
        style="--sidebar-width: 16rem; --sidebar-width-icon: 3rem; --sidebar-width-mobile: 18rem;"
        x-data="{
            open: @js((bool) $sidebarOpen),
            openMobile: false,
            isMobile: false,
            get state() { return this.open ? 'expanded' : 'collapsed' },
            toggleSidebar() {
                if (this.isMobile) { this.openMobile = !this.openMobile; }
                else { this.open = !this.open; }
            },
            init() {
                const mq = window.matchMedia('(max-width: 767px)');
                this.isMobile = mq.matches;
                mq.addEventListener('change', e => { this.isMobile = e.matches });
                this.$watch('open', v => {
                    document.cookie = `sidebar_state=${v}; path=/; max-age=604800`;
                });
                window.addEventListener('keydown', e => {
                    if (e.key === 'b' && (e.metaKey || e.ctrlKey)) {
                        e.preventDefault();
                        this.toggleSidebar();
                    }
                });
            },
        }"
    >
        <x-laralcn.sidebar side="left" collapsible="icon">
            <x-laralcn.sidebar.header>
                <x-laralcn.sidebar.menu>
                    <x-laralcn.sidebar.menu-item>
                        <x-laralcn.sidebar.menu-button
                            size="lg"
                            href="{{ $dashboardUrl }}"
                            tooltip="TheraLink"
                            class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        >
                            <div class="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                                @if (filled($brandLogo))
                                    <img src="{{ $brandLogo }}" alt="TheraLink" class="size-8 object-contain" />
                                @else
                                    <span class="text-xs font-bold">TL</span>
                                @endif
                            </div>
                            <div class="grid flex-1 text-left text-sm leading-tight">
                                <span class="truncate font-medium">TheraLink</span>
                                <span class="truncate text-xs text-muted-foreground">Physio</span>
                            </div>
                        </x-laralcn.sidebar.menu-button>
                    </x-laralcn.sidebar.menu-item>
                </x-laralcn.sidebar.menu>
            </x-laralcn.sidebar.header>

            <x-laralcn.sidebar.content>
                @foreach ($navGroups as $group)
                    @php
                        $groupLabel = $group->getLabel();
                        $items = $group->getItems();
                    @endphp
                    <x-laralcn.sidebar.group>
                        @if (filled($groupLabel))
                            <x-laralcn.sidebar.group-label>{{ $groupLabel }}</x-laralcn.sidebar.group-label>
                        @endif
                        <x-laralcn.sidebar.menu>
                            @foreach ($items as $item)
                                @php
                                    /** @var NavigationItem $item */
                                    if ($item->isHidden()) {
                                        continue;
                                    }
                                    $url = $item->getUrl();
                                    if ($url === null) {
                                        continue;
                                    }
                                    $label = $item->getLabel();
                                    $isActive = $item->isActive();
                                    $icon = $item->getIcon();
                                @endphp
                                <x-laralcn.sidebar.menu-item wire:key="laralcn-nav-{{ md5($url.$label) }}">
                                    <x-laralcn.sidebar.menu-button
                                        href="{{ $url }}"
                                        :is-active="$isActive"
                                        tooltip="{{ $label }}"
                                    >
                                        @if ($icon)
                                            <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
                                        @endif
                                        <span>{{ $label }}</span>
                                    </x-laralcn.sidebar.menu-button>
                                </x-laralcn.sidebar.menu-item>
                            @endforeach
                        </x-laralcn.sidebar.menu>
                    </x-laralcn.sidebar.group>
                    @if (! $loop->last)
                        <x-laralcn.sidebar.separator />
                    @endif
                @endforeach
            </x-laralcn.sidebar.content>

            <x-laralcn.sidebar.footer>
                <x-laralcn.sidebar.menu>
                    <x-laralcn.sidebar.menu-item>
                        <x-laralcn.dropdown-menu align="end">
                            <x-slot:trigger>
                                <x-laralcn.sidebar.menu-button
                                    size="lg"
                                    tooltip="Account"
                                    class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                                >
                                    <x-laralcn.avatar
                                        class="size-8 rounded-lg"
                                        fallback="{{ strtoupper(mb_substr($userName, 0, 1)) }}"
                                    />
                                    <div class="grid flex-1 text-left text-sm leading-tight">
                                        <span class="truncate font-medium">{{ $userName }}</span>
                                        <span class="truncate text-xs text-muted-foreground">{{ $userEmail }}</span>
                                    </div>
                                </x-laralcn.sidebar.menu-button>
                            </x-slot:trigger>
                            @if ($canOpenSettings)
                                <a
                                    href="{{ $settingsUrl }}"
                                    class="flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground"
                                >
                                    Account Settings
                                </a>
                            @endif
                            <form method="POST" action="{{ $logoutUrl }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground"
                                >
                                    Sign out
                                </button>
                            </form>
                        </x-laralcn.dropdown-menu>
                    </x-laralcn.sidebar.menu-item>
                </x-laralcn.sidebar.menu>
            </x-laralcn.sidebar.footer>

            <x-laralcn.sidebar.rail />
        </x-laralcn.sidebar>

        <div class="physio-laralcn-shell__inset relative flex min-h-svh flex-1 flex-col bg-background min-w-0">
            <header class="physio-laralcn-shell__header relative flex h-12 shrink-0 items-center gap-2 border-b border-border px-4 py-2 md:px-5">
                <div class="flex min-w-0 flex-1 items-center gap-2 pr-2">
                    <x-laralcn.sidebar.trigger class="-ml-1" />
                    <x-laralcn.separator orientation="vertical" class="mr-1 h-4" />

                    <x-laralcn.breadcrumb class="min-w-0">
                        <x-laralcn.breadcrumb.list>
                            @foreach ($breadcrumbItems as $index => $crumb)
                                @if ($index > 0)
                                    <x-laralcn.breadcrumb.separator class="hidden md:block" />
                                @endif
                                <x-laralcn.breadcrumb.item @class(['hidden md:block' => $index < count($breadcrumbItems) - 1])>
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
                ])

                <div class="physio-laralcn-shell__header-account relative z-30 ml-auto flex shrink-0 items-center">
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
            </header>

            <div class="physio-laralcn-shell__body flex flex-1 flex-col min-h-0">

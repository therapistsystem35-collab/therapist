{{--
  Shared LaralCN sidebar nav groups (collapsible).
  Expects: $navGroups (Filament NavigationGroup[]), $panelId (string)
--}}
@php
    use Filament\Navigation\NavigationItem;
@endphp

@foreach ($navGroups as $group)
    @php
        $groupLabel = $group->getLabel();
        $items = $group->getItems();
        $isCollapsible = filled($groupLabel) && $group->isCollapsible();
        $groupIsActive = $group->isActive();
        $startsOpen = $groupIsActive || ! $group->isCollapsed();
        $persistKey = $isCollapsible
            ? 'laralcn.navGroup.'.$panelId.'.'.md5((string) $groupLabel)
            : null;
    @endphp

    <x-laralcn.sidebar.group class="p-0 px-2 py-0.5">
        @if ($isCollapsible)
            <x-laralcn.collapsible
                :open="$startsOpen"
                :persist-key="$persistKey"
                :force-open="$groupIsActive"
                class="w-full"
            >
                <x-laralcn.collapsible.trigger
                    class="flex h-8 w-full shrink-0 items-center gap-2 rounded-md px-2 text-xs font-medium text-sidebar-foreground/70 outline-none ring-sidebar-ring transition-[margin,opacity,colors] duration-200 ease-linear hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 group-data-[collapsible=icon]:-mt-8 group-data-[collapsible=icon]:opacity-0"
                >
                    <span class="truncate">{{ $groupLabel }}</span>
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        class="ml-auto size-3.5 shrink-0 transition-transform duration-200 ease-out"
                        x-bind:class="open ? 'rotate-90' : ''"
                        aria-hidden="true"
                    >
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </x-laralcn.collapsible.trigger>

                <x-laralcn.collapsible.content>
                    <x-laralcn.sidebar.menu>
                        @foreach ($items as $item)
                            @php
                                /** @var NavigationItem $item */
                                if ($item->isHidden()) {
                                    continue;
                                }
                                $isUpgradingNavItem = ($item->getExtraAttributes()['data-nav-ghost'] ?? null) === 'upgrading';
                                $url = $item->getUrl();
                                if ($url === null && ! $isUpgradingNavItem) {
                                    continue;
                                }
                                $label = $item->getLabel();
                                $isActive = $item->isActive();
                                $icon = $item->getIcon();
                                $shouldOpenUrlInNewTab = $item->shouldOpenUrlInNewTab();
                                $urlPath = trim((string) (parse_url((string) $url, PHP_URL_PATH) ?? ''), '/');
                                $isNotificationsItem = $urlPath === 'notifications' || str_ends_with($urlPath, '/notifications');
                                $isContactSubmissionsItem = $urlPath === 'contact-submissions' || str_ends_with($urlPath, '/contact-submissions');
                            @endphp
                            <x-laralcn.sidebar.menu-item wire:key="laralcn-nav-{{ md5(($url ?? 'ghost').$label) }}">
                                @if ($isUpgradingNavItem)
                                    <x-laralcn.sidebar.menu-button
                                        :is-active="false"
                                        tooltip="Upgrading"
                                        disabled
                                        aria-disabled="true"
                                        data-nav-ghost="upgrading"
                                    >
                                        @if ($icon)
                                            <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
                                        @endif
                                        <span>{{ $label }}</span>
                                    </x-laralcn.sidebar.menu-button>
                                    <x-laralcn.sidebar.menu-badge class="tl-nav-upgrading-badge">Upgrading</x-laralcn.sidebar.menu-badge>
                                @else
                                <x-laralcn.sidebar.menu-button
                                    href="{{ $url }}"
                                    :is-active="$isActive"
                                    tooltip="{{ $label }}"
                                    :target="$shouldOpenUrlInNewTab ? '_blank' : null"
                                    :rel="$shouldOpenUrlInNewTab ? 'noopener noreferrer' : null"
                                >
                                    @if ($icon)
                                        <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
                                    @endif
                                    <span>{{ $label }}</span>
                                </x-laralcn.sidebar.menu-button>
                                @endif
                                @if ($isNotificationsItem)
                                    @livewire(\App\Livewire\NotificationBadge::class, key('laralcn-notification-badge-'.$panelId.'-'.md5($url)))
                                @endif
                                @if ($isContactSubmissionsItem)
                                    @livewire(\App\Livewire\ContactSubmissionBadge::class, key('laralcn-contact-submission-badge-'.$panelId.'-'.md5($url)))
                                @endif
                            </x-laralcn.sidebar.menu-item>
                        @endforeach
                    </x-laralcn.sidebar.menu>
                </x-laralcn.collapsible.content>
            </x-laralcn.collapsible>
        @else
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
                        $isUpgradingNavItem = ($item->getExtraAttributes()['data-nav-ghost'] ?? null) === 'upgrading';
                        $url = $item->getUrl();
                        if ($url === null && ! $isUpgradingNavItem) {
                            continue;
                        }
                        $label = $item->getLabel();
                        $isActive = $item->isActive();
                        $icon = $item->getIcon();
                        $shouldOpenUrlInNewTab = $item->shouldOpenUrlInNewTab();
                        $urlPath = trim((string) (parse_url((string) $url, PHP_URL_PATH) ?? ''), '/');
                        $isNotificationsItem = $urlPath === 'notifications' || str_ends_with($urlPath, '/notifications');
                        $isContactSubmissionsItem = $urlPath === 'contact-submissions' || str_ends_with($urlPath, '/contact-submissions');
                    @endphp
                    <x-laralcn.sidebar.menu-item wire:key="laralcn-nav-{{ md5(($url ?? 'ghost').$label) }}">
                        @if ($isUpgradingNavItem)
                            <x-laralcn.sidebar.menu-button
                                :is-active="false"
                                tooltip="Upgrading"
                                disabled
                                aria-disabled="true"
                                data-nav-ghost="upgrading"
                            >
                                @if ($icon)
                                    <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
                                @endif
                                <span>{{ $label }}</span>
                            </x-laralcn.sidebar.menu-button>
                            <x-laralcn.sidebar.menu-badge class="tl-nav-upgrading-badge">Upgrading</x-laralcn.sidebar.menu-badge>
                        @else
                        <x-laralcn.sidebar.menu-button
                            href="{{ $url }}"
                            :is-active="$isActive"
                            tooltip="{{ $label }}"
                            :target="$shouldOpenUrlInNewTab ? '_blank' : null"
                            :rel="$shouldOpenUrlInNewTab ? 'noopener noreferrer' : null"
                        >
                            @if ($icon)
                                <x-filament::icon :icon="$icon" class="size-4 shrink-0" />
                            @endif
                            <span>{{ $label }}</span>
                        </x-laralcn.sidebar.menu-button>
                        @endif
                        @if ($isNotificationsItem)
                            @livewire(\App\Livewire\NotificationBadge::class, key('laralcn-notification-badge-'.$panelId.'-'.md5($url)))
                        @endif
                        @if ($isContactSubmissionsItem)
                            @livewire(\App\Livewire\ContactSubmissionBadge::class, key('laralcn-contact-submission-badge-'.$panelId.'-'.md5($url)))
                        @endif
                    </x-laralcn.sidebar.menu-item>
                @endforeach
            </x-laralcn.sidebar.menu>
        @endif
    </x-laralcn.sidebar.group>
@endforeach

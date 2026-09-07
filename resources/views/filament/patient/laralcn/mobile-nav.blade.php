{{-- Uses the same destinations and unread badge as the existing patient navigation. --}}
<nav class="pt-mobile-nav" aria-label="Main navigation">
    @foreach ($navGroups as $group)
        @foreach ($group->getItems() as $item)
            @continue($item->isHidden() || ! $item->getUrl())
            @php
                $url = $item->getUrl();
                $isHome = rtrim($url, '/') === rtrim($dashboardUrl, '/');
                $isNotifications = str_ends_with(rtrim($url, '/'), '/notifications');
            @endphp
            <a href="{{ $url }}" class="pt-mobile-nav__link" @if ($item->isActive()) aria-current="page" @endif>
                <span class="pt-mobile-nav__icon">
                    @if ($item->getIcon())
                        <x-filament::icon :icon="$item->getIcon()" />
                    @endif
                    @if ($isNotifications)
                        @livewire(\App\Livewire\NotificationBadge::class, ['variant' => 'laralcn'], key('patient-mobile-notification-badge'))
                    @endif
                </span>
                <span>{{ $isHome ? 'Treatment' : $item->getLabel() }}</span>
            </a>
        @endforeach
    @endforeach
</nav>

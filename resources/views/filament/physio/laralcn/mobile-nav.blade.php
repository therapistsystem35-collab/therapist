@php
    // Use Filament's filtered navigation so locked/hidden pages stay hidden.
    $primaryDestinations = [
        \App\Filament\Physio\Pages\Dashboard::getUrl(panel: 'physio') => ['Home', 'heroicon-o-home'],
        \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') => ['Patients', 'heroicon-o-users'],
        \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') => ['Appointments', 'heroicon-o-calendar-days'],
    ];
    $mobilePrimary = [];
    $mobileMore = [];
    foreach ($navGroups as $group) {
        foreach ($group->getItems() as $item) {
            if ($item->isHidden() || $item->getUrl() === null) {
                continue;
            }
            $url = $item->getUrl();
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            $active = $item->isActive()
                || ($path !== trim((string) parse_url($dashboardUrl, PHP_URL_PATH), '/')
                    && request()->is($path.'/*'));
            // Plan-locked (LocksBehindPlanFeature): same plan pill and screen-reader text as the sidebar.
            $locked = ($item->getExtraAttributes()['data-plan-locked'] ?? null) === 'true';
            $entry = ['url' => $url, 'label' => $item->getLabel(), 'icon' => $item->getIcon(),
                'active' => $active, 'newTab' => $item->shouldOpenUrlInNewTab(),
                'planPill' => $locked ? (string) $item->getBadge() : null,
                'planLockText' => $locked ? (string) ($item->getBadgeTooltip() ?? 'Not on your plan') : null,
                'planLock' => $locked ? [
                    'title' => (string) ($item->getExtraAttributes()['data-plan-lock-title'] ?? $item->getLabel()),
                    'body' => (string) ($item->getExtraAttributes()['data-plan-lock-body'] ?? ''),
                    'chip' => (string) ($item->getExtraAttributes()['data-plan-lock-chip'] ?? $item->getBadge()),
                ] : null];
            if (isset($primaryDestinations[$url])) {
                [$entry['label'], $entry['icon']] = $primaryDestinations[$url];
                $mobilePrimary[$url] = $entry;
            } else {
                $mobileMore[] = $entry;
            }
        }
    }
    $moreActive = collect($mobileMore)->contains('active', true);
@endphp

<div class="physio-mobile-navigation"
    x-data="{ moreOpen: false }"
    @resize.window="if (window.innerWidth >= 768 && moreOpen) $refs.moreDialog.close()"
    x-on:livewire:navigating.window="if (moreOpen) $refs.moreDialog.close()"
>
    <nav class="physio-mobile-nav" aria-label="Mobile navigation">
        @foreach ($primaryDestinations as $url => $destination)
            @if (isset($mobilePrimary[$url]))
                @php($entry = $mobilePrimary[$url])
                <a href="{{ $entry['url'] }}" wire:navigate class="physio-mobile-nav__item"
                    @if ($entry['active']) aria-current="page" @endif>
                    <x-filament::icon :icon="$entry['icon']" class="physio-mobile-nav__icon" />
                    <span>{{ $entry['label'] }}</span>
                </a>
            @endif
        @endforeach
        <button type="button" class="physio-mobile-nav__item {{ $moreActive ? 'is-active' : '' }}"
            aria-haspopup="dialog" aria-controls="physio-mobile-more" :aria-expanded="moreOpen"
            @click="$refs.moreDialog.showModal(); moreOpen = true">
            <x-filament::icon icon="heroicon-o-ellipsis-horizontal" class="physio-mobile-nav__icon" />
            <span>More</span>
        </button>
    </nav>

    <dialog id="physio-mobile-more" x-ref="moreDialog" class="physio-mobile-more"
        aria-labelledby="physio-mobile-more-title"
        @close="moreOpen = false"
        @click="if ($event.target === $el) { const r = $el.getBoundingClientRect(); if ($event.clientX < r.left || $event.clientX > r.right || $event.clientY < r.top || $event.clientY > r.bottom) $el.close(); }">
        <header class="physio-mobile-more__header">
            <h2 id="physio-mobile-more-title">More</h2>
            <button type="button" class="physio-mobile-more__close" aria-label="Close More menu"
                autofocus @click="$refs.moreDialog.close()">
                <x-filament::icon icon="heroicon-o-x-mark" class="physio-mobile-nav__icon" />
            </button>
        </header>
        <nav class="physio-mobile-more__links" aria-label="More destinations">
            @foreach ($mobileMore as $entry)
                {{-- A plan-locked entry is a plain link (no wire:navigate): a plain click closes More and
                     opens the upsell dialog (plan-lock-dialog); a new tab still gets the lock screen. --}}
                <a href="{{ $entry['url'] }}" class="physio-mobile-more__link"
                    @if (! $entry['newTab'] && $entry['planLock'] === null) wire:navigate @endif
                    @if ($entry['active']) aria-current="page" @endif
                    @if ($entry['newTab']) target="_blank" rel="noopener noreferrer" @endif
                    @if ($entry['planLock'] !== null)
                        data-plan-locked="true"
                        data-plan-lock-dialog
                        aria-haspopup="dialog"
                        data-plan-lock-title="{{ $entry['planLock']['title'] }}"
                        data-plan-lock-body="{{ $entry['planLock']['body'] }}"
                        data-plan-lock-chip="{{ $entry['planLock']['chip'] }}"
                    @endif>
                    @if ($entry['planPill'] !== null)
                        <x-filament::icon icon="heroicon-o-lock-closed" class="physio-mobile-nav__icon" />
                        <span class="tl-nav-plan-lock__label">{{ $entry['label'] }}<span class="tl-nav-plan-lock__sr">, locked. {{ $entry['planLockText'] }}.</span></span>
                        <span class="tl-nav-plan-lock__pill" title="{{ $entry['planLockText'] }}" aria-hidden="true" data-plan-pill>{{ $entry['planPill'] }}</span>
                    @else
                        <x-filament::icon :icon="$entry['icon'] ?: 'heroicon-o-squares-2x2'" class="physio-mobile-nav__icon" />
                        <span>{{ $entry['label'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
        <form method="POST" action="{{ $logoutUrl }}" class="physio-mobile-more__footer">
            @csrf
            <button type="submit" class="physio-mobile-more__link">
                <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="physio-mobile-nav__icon" />
                <span>Sign out</span>
            </button>
        </form>
    </dialog>
</div>

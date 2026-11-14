{{--
  One LaralCN sidebar nav item (used by sidebar-nav-groups for collapsible and plain groups).
  Expects: $item (Filament NavigationItem, not hidden, with a URL or the "upgrading" ghost), $panelId.

  Plan-locked item (data-plan-locked, set by App\Filament\Physio\Concerns\LocksBehindPlanFeature):
  drawn with a tinted dashed outline, a lock in place of its icon (a lock badge on the icon when
  collapsed), and a plan pill (the item's badge, e.g. "Basic") with the badge tooltip ("Available
  on the Basic plan"). A locked item shows the pill, never a count. Its href stays the real page
  (the lock screen, for a new tab or without JS) but it skips wire:navigate: a plain click opens
  the upsell dialog (filament.physio.laralcn.plan-lock-dialog) from its data-plan-lock-* copy.
  Styles: public/css/filament/Physio/laralcn-sidebar.css (prefix tl-nav-plan-lock).
--}}
@php
    $isUpgradingNavItem = ($item->getExtraAttributes()['data-nav-ghost'] ?? null) === 'upgrading';
    $isPlanLocked = ($item->getExtraAttributes()['data-plan-locked'] ?? null) === 'true';
    $url = $item->getUrl();
    $label = $item->getLabel();
    $isActive = $item->isActive();
    $icon = $item->getIcon();
    $shouldOpenUrlInNewTab = $item->shouldOpenUrlInNewTab();
    $urlPath = trim((string) (parse_url((string) $url, PHP_URL_PATH) ?? ''), '/');
    $isNotificationsItem = ! $isPlanLocked && ($urlPath === 'notifications' || str_ends_with($urlPath, '/notifications'));
    $isContactSubmissionsItem = ! $isPlanLocked && ($urlPath === 'contact-submissions' || str_ends_with($urlPath, '/contact-submissions'));
    $planPill = $isPlanLocked ? (string) $item->getBadge() : null;
    $planLockText = $isPlanLocked ? (string) ($item->getBadgeTooltip() ?? 'Not on your plan') : null;
    $extraAttributes = $item->getExtraAttributes();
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
    @elseif ($isPlanLocked)
        <x-laralcn.sidebar.menu-button
            href="{{ $url }}"
            :is-active="$isActive"
            tooltip="{{ $label }} · {{ $planLockText }}"
            :target="$shouldOpenUrlInNewTab ? '_blank' : null"
            :rel="$shouldOpenUrlInNewTab ? 'noopener noreferrer' : null"
            :navigate="false"
            data-plan-locked="true"
            data-plan-lock-dialog
            aria-haspopup="dialog"
            data-plan-lock-title="{{ $extraAttributes['data-plan-lock-title'] ?? $label }}"
            data-plan-lock-body="{{ $extraAttributes['data-plan-lock-body'] ?? '' }}"
            data-plan-lock-chip="{{ $extraAttributes['data-plan-lock-chip'] ?? $planPill }}"
        >
            @if ($icon)
                <span class="tl-nav-plan-lock__icon" aria-hidden="true">
                    <x-filament::icon :icon="$icon" class="tl-nav-plan-lock__icon-main size-4 shrink-0" />
                    <x-filament::icon icon="heroicon-m-lock-closed" class="tl-nav-plan-lock__icon-lock" />
                </span>
            @endif
            <span class="tl-nav-plan-lock__label">{{ $label }}<span class="tl-nav-plan-lock__sr">, locked. {{ $planLockText }}.</span></span>
            <span class="tl-nav-plan-lock__pill" title="{{ $planLockText }}" aria-hidden="true" data-plan-pill>{{ $planPill }}</span>
        </x-laralcn.sidebar.menu-button>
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

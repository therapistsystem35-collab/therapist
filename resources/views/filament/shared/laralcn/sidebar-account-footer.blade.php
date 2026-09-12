@props([
    'userName',
    'userEmail' => '',
    'userAvatarUrl' => null,
    'logoutUrl',
    'settingsUrl' => null,
])

@php
    $avatarFallback = strtoupper(mb_substr($userName, 0, 1));
@endphp

<x-laralcn.sidebar.footer class="laralcn-sidebar-account-footer">
    <div class="laralcn-sidebar-account">
        @if (filled($settingsUrl))
            <a
                href="{{ $settingsUrl }}"
                wire:navigate
                class="laralcn-sidebar-account-identity laralcn-sidebar-account-identity--link"
            >
                <x-laralcn.avatar
                    class="laralcn-sidebar-account-avatar size-8 shrink-0 rounded-lg"
                    src="{{ $userAvatarUrl }}"
                    fallback="{{ $avatarFallback }}"
                />
                <div class="laralcn-sidebar-account-copy min-w-0 flex-1 group-data-[collapsible=icon]:hidden">
                    <p class="laralcn-sidebar-account-name truncate">{{ $userName }}</p>
                    @if (filled($userEmail))
                        <p class="laralcn-sidebar-account-email truncate">{{ $userEmail }}</p>
                    @endif
                </div>
            </a>
        @else
            <div class="laralcn-sidebar-account-identity">
                <x-laralcn.avatar
                    class="laralcn-sidebar-account-avatar size-8 shrink-0 rounded-lg"
                    src="{{ $userAvatarUrl }}"
                    fallback="{{ $avatarFallback }}"
                />
                <div class="laralcn-sidebar-account-copy min-w-0 flex-1 group-data-[collapsible=icon]:hidden">
                    <p class="laralcn-sidebar-account-name truncate">{{ $userName }}</p>
                    @if (filled($userEmail))
                        <p class="laralcn-sidebar-account-email truncate">{{ $userEmail }}</p>
                    @endif
                </div>
            </div>
        @endif

        <form method="POST" action="{{ $logoutUrl }}" class="laralcn-sidebar-logout-form shrink-0">
            @csrf
            <button
                type="submit"
                class="laralcn-sidebar-logout-btn"
                title="Sign out"
                aria-label="Sign out"
            >
                <x-heroicon-o-arrow-right-on-rectangle class="size-4 shrink-0" aria-hidden="true" />
                <span class="laralcn-sidebar-logout-label group-data-[collapsible=icon]:hidden">Sign out</span>
            </button>
        </form>
    </div>
</x-laralcn.sidebar.footer>

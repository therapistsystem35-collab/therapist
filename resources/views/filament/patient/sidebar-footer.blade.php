@php
    $user = filament()->auth()->user();
@endphp

@if ($user)
    <div class="pt-sidebar-footer">
        <div class="pt-sidebar-avatar">
            {{ strtoupper(substr($user->first_name ?? '?', 0, 1) . substr($user->last_name ?? '', 0, 1)) }}
        </div>

        <div class="pt-sidebar-info">
            <p class="pt-sidebar-name">{{ \App\Domains\Users\Presenters\UserNamePresenter::format($user) }}</p>
            <p class="pt-sidebar-role">Patient</p>
        </div>

        <form action="{{ filament()->getLogoutUrl() }}" method="post" class="pt-sidebar-logout-form">
            @csrf
            <button type="submit" class="pt-sidebar-logout-btn" title="Sign out">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M15 17l5-5-5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M20 12H9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M12 19H7a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
        </form>
    </div>
@endif

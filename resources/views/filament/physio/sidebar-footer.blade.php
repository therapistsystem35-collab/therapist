@php
    use App\Domains\Users\Enums\UserRole;
    use App\Filament\Physio\Pages\Settings;
    use Illuminate\Support\Str;

    $user = filament()->auth()->user();
    $roleLabel = $user
        ? match ($user->role) {
            UserRole::Therapist => $user->therapistProfile?->type !== null
                ? Str::of($user->therapistProfile->type->value)->headline()->toString()
                : 'Therapist',
            default => Str::of($user->role->value)->headline()->toString(),
        }
        : null;
@endphp

@if ($user)
    <div x-data="physioSidebarFooter()" class="physio-sidebar-profile">
        <div class="physio-sidebar-profile-card">
            <div class="physio-sidebar-profile-head">
                <x-filament-panels::avatar.user
                    :user="$user"
                    loading="lazy"
                />

                <div
                    x-show="$store.sidebar.isOpen"
                    x-transition.opacity.duration.150ms
                    class="physio-sidebar-profile-copy"
                >
                    <p class="physio-sidebar-profile-name">{{ filament()->getUserName($user) }}</p>
                    <p class="physio-sidebar-profile-role">{{ $roleLabel }}</p>
                </div>
            </div>

            <div
                x-show="$store.sidebar.isOpen"
                x-transition.opacity.duration.150ms
                class="physio-sidebar-profile-actions"
            >
                <a href="{{ Settings::getUrl(panel: 'physio') }}" class="physio-sidebar-profile-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M10.325 4.317a1 1 0 0 1 1.35-.936l.987.438a1 1 0 0 0 .838 0l.987-.438a1 1 0 0 1 1.35.936l.073 1.074a1 1 0 0 0 .52.81l.923.53a1 1 0 0 1 .365 1.366l-.512.947a1 1 0 0 0 0 .956l.512.947a1 1 0 0 1-.365 1.366l-.923.53a1 1 0 0 0-.52.81l-.073 1.074a1 1 0 0 1-1.35.936l-.987-.438a1 1 0 0 0-.838 0l-.987.438a1 1 0 0 1-1.35-.936l-.073-1.074a1 1 0 0 0-.52-.81l-.923-.53a1 1 0 0 1-.365-1.366l.512-.947a1 1 0 0 0 0-.956l-.512-.947a1 1 0 0 1 .365-1.366l.923-.53a1 1 0 0 0 .52-.81l.073-1.074Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M12 15.25a3.25 3.25 0 1 0 0-6.5 3.25 3.25 0 0 0 0 6.5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Settings</span>
                </a>

                <form action="{{ filament()->getLogoutUrl() }}" method="post" class="physio-sidebar-profile-form">
                    @csrf

                    <button type="submit" class="physio-sidebar-profile-link physio-sidebar-profile-link-danger">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M15 17l5-5-5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M20 12H9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M12 19H7a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/sidebar-footer.js') }}"></script>
@endif

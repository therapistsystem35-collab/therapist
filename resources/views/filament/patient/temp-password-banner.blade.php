@php
    /** @var \App\Domains\Users\Models\User|null $bannerUser */
    $bannerUser = auth()->user();
@endphp

@if ($bannerUser?->isPatient() && (bool) ($bannerUser->is_temporary_password ?? false))
    <div
        class="tp-banner"
        role="alert"
        aria-live="polite"
    >
        <svg class="tp-banner__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
        </svg>
        <span class="tp-banner__text">
            You are using a temporary password.
            <a href="{{ \App\Filament\Patient\Pages\ChangePassword::getUrl(panel: 'patient') }}" class="tp-banner__link">
                Change it in Account Settings →
            </a>
        </span>
    </div>

    <style>
        .tp-banner {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 20px;
            background: #fef3c7;
            border-bottom: 1px solid #fcd34d;
            font-size: 13px;
            font-weight: 500;
            color: #92400e;
        }

        .tp-banner__icon {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            color: #d97706;
        }

        .tp-banner__link {
            text-decoration: underline;
            color: #b45309;
            font-weight: 600;
        }

        .tp-banner__link:hover {
            color: #92400e;
        }
    </style>
@endif

<x-filament::page>
    <link
        href="{{ asset('css/filament/Patient/Pages/change-password.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/change-password.css')) ? filemtime(public_path('css/filament/Patient/Pages/change-password.css')) : 1 }}"
        rel="stylesheet"
    >

    <div class="pt-page">

        <div class="pt-cp-layout">

            {{-- ── Left: form card ───────────────────────────────── --}}
            <div class="pt-cp-main">

                {{-- Header --}}
                <div class="pt-cp-card-header">
                    <div class="pt-cp-header-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="pt-cp-title">Change Password</h2>
                        <p class="pt-cp-subtitle">Update your account password</p>
                    </div>
                </div>

                {{-- Form --}}
                <form
                    wire:submit.prevent="changePassword"
                    x-data="{ showCurrent: false, showNew: false, showConfirm: false }"
                    class="pt-cp-form"
                >

                    {{-- Current password --}}
                    <div class="pt-field">
                        <label for="current_password" class="pt-label">Current password</label>
                        <div class="pt-input-wrap">
                            <input
                                :type="showCurrent ? 'text' : 'password'"
                                id="current_password"
                                wire:model="currentPassword"
                                autocomplete="current-password"
                                class="pt-input @error('currentPassword') pt-input--error @enderror"
                                placeholder="Enter current password"
                            >
                            <button type="button" class="pt-eye-btn" @click="showCurrent = !showCurrent" aria-label="Toggle visibility">
                                <span x-show="!showCurrent">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                    </svg>
                                </span>
                                <span x-show="showCurrent" x-cloak>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                    </svg>
                                </span>
                            </button>
                        </div>
                        @error('currentPassword')
                            <p class="pt-field-error">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/>
                                </svg>
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    {{-- New password --}}
                    <div class="pt-field">
                        <label for="new_password" class="pt-label">New password</label>
                        <div class="pt-input-wrap">
                            <input
                                :type="showNew ? 'text' : 'password'"
                                id="new_password"
                                wire:model="newPassword"
                                autocomplete="new-password"
                                class="pt-input @error('newPassword') pt-input--error @enderror"
                                placeholder="Enter new password"
                            >
                            <button type="button" class="pt-eye-btn" @click="showNew = !showNew" aria-label="Toggle visibility">
                                <span x-show="!showNew">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                    </svg>
                                </span>
                                <span x-show="showNew" x-cloak>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                    </svg>
                                </span>
                            </button>
                        </div>
                        @error('newPassword')
                            <p class="pt-field-error">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/>
                                </svg>
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    {{-- Confirm password --}}
                    <div class="pt-field">
                        <label for="new_password_confirmation" class="pt-label">Confirm new password</label>
                        <div class="pt-input-wrap">
                            <input
                                :type="showConfirm ? 'text' : 'password'"
                                id="new_password_confirmation"
                                wire:model="newPasswordConfirmation"
                                autocomplete="new-password"
                                class="pt-input @error('newPasswordConfirmation') pt-input--error @enderror"
                                placeholder="Repeat new password"
                            >
                            <button type="button" class="pt-eye-btn" @click="showConfirm = !showConfirm" aria-label="Toggle visibility">
                                <span x-show="!showConfirm">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                    </svg>
                                </span>
                                <span x-show="showConfirm" x-cloak>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                    </svg>
                                </span>
                            </button>
                        </div>
                        @error('newPasswordConfirmation')
                            <p class="pt-field-error">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/>
                                </svg>
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    {{-- Submit --}}
                    <button type="submit" class="pt-cp-submit" wire:loading.attr="disabled">
                        <span wire:loading.remove>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                            </svg>
                            Update Password
                        </span>
                        <span wire:loading class="pt-cp-loading">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" class="pt-spin">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/>
                            </svg>
                            Updating…
                        </span>
                    </button>
                </form>
            </div>

            {{-- ── Right: security tips sidebar ─────────────────── --}}
            <div class="pt-cp-sidebar">
                <div class="pt-cp-tips-header">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/>
                    </svg>
                    Password tips
                </div>
                <ul class="pt-cp-tips-list">
                    @foreach ([
                        'Use at least 8 characters',
                        'Mix uppercase and lowercase letters',
                        'Add numbers and symbols',
                        'Avoid using personal information',
                        'Never reuse passwords across sites',
                    ] as $tip)
                        <li class="pt-cp-tip">
                            <span class="pt-cp-tip-icon">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                                </svg>
                            </span>
                            {{ $tip }}
                        </li>
                    @endforeach
                </ul>
            </div>

        </div>

    </div>
</x-filament::page>

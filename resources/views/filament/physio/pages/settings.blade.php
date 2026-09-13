<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/settings.css')) }}" rel="stylesheet">
    @endpush

    @php
        $tabs = [
            'profile' => 'Profile',
            'appointment' => 'Appointment',
            'security' => 'Security',
        ];
        $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
    @endphp

    <div
        class="tm-settings-page"
        x-data="{
            activeTab: @js($activeTab),
            setTab(tab) {
                this.activeTab = tab;
            },
        }"
    >
        <header class="tm-settings-page__header">
            <div>
                <h1 class="tm-settings-page__title">Settings</h1>
                <p class="tm-settings-page__subtitle">
                    Manage your profile and account security.
                </p>
            </div>
        </header>

        <nav class="tm-settings-tabs" aria-label="Settings sections">
            @foreach ($tabs as $key => $label)
                <button
                    type="button"
                    class="tm-settings-tab"
                    x-bind:class="{ 'is-active': activeTab === @js($key) }"
                    x-bind:aria-current="activeTab === @js($key) ? 'page' : null"
                    x-on:click="setTab(@js($key))"
                >
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        <div class="tm-settings-panel" x-show="activeTab === 'profile'" x-cloak>
            @if (app()->runningUnitTests())
                @include('filament.physio.pages.settings.partials.profile-panel')
            @else
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsProfileTab::class, key('physio-settings-profile'))
            @endif
        </div>

        <div class="tm-settings-panel tm-settings-appointment" x-show="activeTab === 'appointment'" x-cloak>
            <div class="tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout @unless($appointmentRemindersEnabled) appt-settings-layout--locations-only @endunless">
                @if (app()->runningUnitTests())
                    <div class="appt-settings-stack">
                        @include('filament.physio.pages.settings.partials.reminders-panel')
                        @include('filament.physio.pages.settings.partials.locations-panel')
                    </div>
                    <x-confirm-modal
                        title="Change reminder timing?"
                        subtitle="This applies to all patients with upcoming appointments."
                        alpine-show="reminderModeConfirmOpen"
                        lock-when="reminderModeConfirmSubmitting"
                        dialog-id="physio-reminder-mode-confirm"
                    >
                        <p class="tm-confirm-text">
                            <strong class="tm-confirm-name">24 hours before</strong>
                            — each patient gets a reminder 24 hours before their appointment.
                        </p>
                        <p class="tm-confirm-text">
                            <strong class="tm-confirm-name">Fixed daily time</strong>
                            — every day at this time, for that day's appointments.
                        </p>
                        <p class="tm-confirm-hint">
                            This only updates the form. Click Save to apply it to unsent reminders.
                        </p>
                    </x-confirm-modal>
                @else
                    @if ($appointmentRemindersEnabled)
                        @livewire(\App\Filament\Physio\Livewire\PhysioSettingsRemindersTab::class, key('physio-settings-reminders'))
                    @endif
                    @livewire(\App\Filament\Physio\Livewire\PhysioSettingsLocationsTab::class, key('physio-settings-locations'))
                @endif
            </div>
        </div>

        <div class="tm-settings-panel" x-show="activeTab === 'security'" x-cloak>
            @if (app()->runningUnitTests())
                @include('filament.physio.pages.settings.partials.security-panel')
            @else
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsSecurityTab::class, key('physio-settings-security'))
            @endif
        </div>
    </div>
</x-filament::page>

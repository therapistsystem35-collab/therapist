<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')
    @include('filament.physio.partials.geolocate-js')

    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/settings.css')) }}" rel="stylesheet">
        @if ($bookingTabEnabled ?? false)
            <link href="{{ asset('css/filament/Physio/Pages/booking-settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/booking-settings.css')) }}" rel="stylesheet">
        @endif
    @endpush

    @php
        $tabs = [
            'profile' => 'Profile',
            'appointment' => 'Appointment',
            'exercises' => 'Exercise library',
            'security' => 'Security',
        ];
        $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
        $bookingTabEnabled = (bool) ($bookingTabEnabled ?? false);
        if ($bookingTabEnabled) {
            $tabs = array_slice($tabs, 0, 2, true) + ['booking' => 'Booking'] + array_slice($tabs, 2, null, true);
        }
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
            @livewire(\App\Filament\Physio\Livewire\PhysioSettingsProfileTab::class, key('physio-settings-profile'))
        </div>

        <div class="tm-settings-panel tm-settings-appointment" x-show="activeTab === 'appointment'" x-cloak>
            <div class="tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout @unless($appointmentRemindersEnabled) appt-settings-layout--locations-only @endunless">
                @if ($appointmentRemindersEnabled)
                    @livewire(\App\Filament\Physio\Livewire\PhysioSettingsRemindersTab::class, key('physio-settings-reminders'))
                @endif
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsLocationsTab::class, key('physio-settings-locations'))
            </div>
        </div>

        @if ($bookingTabEnabled)
            <div class="tm-settings-panel" x-show="activeTab === 'booking'" x-cloak>
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsBookingTab::class, key('physio-settings-booking'))
            </div>
        @endif

        @livewire(\App\Filament\Physio\Livewire\PhysioSettingsExerciseLibraryTab::class, key('physio-settings-exercise-library'))
        <div class="tm-settings-panel" x-show="activeTab === 'security'" x-cloak>
            @livewire(\App\Filament\Physio\Livewire\PhysioSettingsSecurityTab::class, key('physio-settings-security'))
        </div>
    </div>
</x-filament::page>

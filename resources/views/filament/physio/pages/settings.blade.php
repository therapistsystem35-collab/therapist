<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')
    @include('filament.physio.partials.geolocate-js')

    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/settings.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/income-statement.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/income-statement.css')) }}" rel="stylesheet">
        @if ($bookingTabEnabled ?? false)
            <link href="{{ asset('css/filament/Physio/Pages/booking-settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/booking-settings.css')) }}" rel="stylesheet">
        @endif
    @endpush

    @php
        $tabs = [
            'profile' => ['label' => 'Profile', 'hint' => 'Name and contact', 'icon' => 'user-circle'],
            'practice' => ['label' => 'Practice', 'hint' => 'Locations and billing', 'icon' => 'building-office-2'],
            'reminders' => ['label' => 'Reminders', 'hint' => 'WhatsApp messages', 'icon' => 'chat-bubble-left-right'],
            'exercises' => ['label' => 'Exercises', 'hint' => 'Default library', 'icon' => 'play-circle'],
            'categories' => ['label' => 'Categories', 'hint' => 'Income and expenses', 'icon' => 'tag'],
            'security' => ['label' => 'Security', 'hint' => 'Password and devices', 'icon' => 'shield-check'],
        ];
        $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
        if (! $appointmentRemindersEnabled) {
            unset($tabs['reminders']);
        }
        $bookingTabEnabled = (bool) ($bookingTabEnabled ?? false);
        if ($bookingTabEnabled) {
            $tabs = array_slice($tabs, 0, 2, true)
                + ['booking' => ['label' => 'Booking', 'hint' => 'Online appointments', 'icon' => 'calendar-days']]
                + array_slice($tabs, 2, null, true);
        }
    @endphp

    <div
        class="tm-settings-page"
        x-data="{
            activeTab: @js($activeTab),
            tabKeys: @js(array_keys($tabs)),
            init() {
                this.$nextTick(() => this.moveIndicator(false));
                window.addEventListener('load', () => this.moveIndicator(false));
                if (document.fonts?.ready) {
                    document.fonts.ready.then(() => this.moveIndicator(false));
                }
            },
            moveIndicator(animate = true) {
                const tab = document.getElementById('settings-tab-' + this.activeTab);
                const bar = this.$refs.indicator;
                if (! tab || ! bar) return;
                const strip = this.$refs.tabs;
                if (strip && strip.scrollWidth > strip.clientWidth) {
                    strip.scrollTo({
                        left: tab.offsetLeft - (strip.clientWidth - tab.offsetWidth) / 2,
                        behavior: animate ? 'smooth' : 'auto',
                    });
                }
                if (! animate) bar.style.transition = 'none';
                if (window.matchMedia('(min-width: 1280px)').matches) {
                    bar.style.transform = 'translateY(' + tab.offsetTop + 'px) scaleY(' + (tab.offsetHeight / 100) + ')';
                } else {
                    bar.style.transform = 'translateX(' + tab.offsetLeft + 'px) scaleX(' + (tab.offsetWidth / 100) + ')';
                }
                bar.style.opacity = '1';
                if (! animate) {
                    void bar.offsetWidth;
                    bar.style.transition = '';
                }
            },
            setTab(tab) {
                this.activeTab = tab;
                this.moveIndicator();
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('section', tab);
                    window.history.replaceState(window.history.state, '', url);
                } catch (e) {}
            },
            onTabKeydown(event) {
                const keys = {
                    ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last',
                };
                if (! (event.key in keys)) return;
                event.preventDefault();
                const count = this.tabKeys.length;
                const current = this.tabKeys.indexOf(this.activeTab);
                const step = keys[event.key];
                const next = step === 'first' ? 0 : step === 'last' ? count - 1 : (current + step + count) % count;
                this.setTab(this.tabKeys[next]);
                this.$nextTick(() => document.getElementById('settings-tab-' + this.tabKeys[next])?.focus());
            },
        }"
    >
        <header class="tm-settings-page__header">
            <div>
                <h1 class="tm-settings-page__title">Settings</h1>
                <p class="tm-settings-page__subtitle">
                    Manage your profile, appointments, exercise library, categories and security.
                </p>
            </div>
        </header>

        <div class="tm-settings-shell">
        <nav class="tm-settings-tabs" x-ref="tabs" role="tablist" aria-label="Settings sections" x-on:keydown="onTabKeydown($event)" x-on:resize.window="moveIndicator(false)">
            @foreach ($tabs as $key => $meta)
                <button
                    type="button"
                    role="tab"
                    id="settings-tab-{{ $key }}"
                    class="tm-settings-tab"
                    x-bind:class="{ 'is-active': activeTab === @js($key) }"
                    x-bind:aria-selected="activeTab === @js($key) ? 'true' : 'false'"
                    x-bind:tabindex="activeTab === @js($key) ? 0 : -1"
                    x-on:click="setTab(@js($key))"
                >
                    <span class="tm-settings-tab__icon" aria-hidden="true">
                        <x-dynamic-component :component="'heroicon-o-'.$meta['icon']" />
                    </span>
                    <span class="tm-settings-tab__text">
                        <span class="tm-settings-tab__label">{{ $meta['label'] }}</span>
                        <span class="tm-settings-tab__hint">{{ $meta['hint'] }}</span>
                    </span>
                </button>
            @endforeach
            <span class="tm-settings-tabs__indicator" x-ref="indicator" aria-hidden="true"></span>
        </nav>

        <div
            class="tm-settings-stage"
            role="tabpanel"
            x-bind:data-tab="activeTab"
            x-bind:aria-labelledby="'settings-tab-' + activeTab"
        >
            <div class="tm-settings-panel tm-tab-section" x-show="activeTab === 'security'" x-cloak>
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsSecurityTab::class, key('physio-settings-security'))
            </div>

            @if ($appointmentRemindersEnabled)
                <div class="tm-settings-panel tm-tab-section tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout appt-settings-layout--reminders-only" x-show="activeTab === 'reminders'" x-cloak>
                    @livewire(\App\Filament\Physio\Livewire\PhysioSettingsRemindersTab::class, key('physio-settings-reminders'))
                </div>
            @endif

            <div class="tm-settings-panel tm-tab-section tm-stage-locations tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout appt-settings-layout--locations-only" x-show="activeTab === 'practice'" x-cloak>
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsLocationsTab::class, key('physio-settings-locations'))
            </div>

            @if ($bookingTabEnabled)
                <div class="tm-settings-panel tm-tab-section" x-show="activeTab === 'booking'" x-cloak>
                    @livewire(\App\Filament\Physio\Livewire\PhysioSettingsBookingTab::class, key('physio-settings-booking'))
                </div>
            @endif

            <div class="tm-settings-panel tm-stage-profile" x-show="['profile', 'practice', 'security'].includes(activeTab)" x-cloak>
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsProfileTab::class, key('physio-settings-profile'))
            </div>

            @livewire(\App\Filament\Physio\Livewire\PhysioSettingsExerciseLibraryTab::class, key('physio-settings-exercise-library'))

            <div class="tm-settings-panel tm-tab-section" x-show="activeTab === 'categories'" x-cloak>
                @livewire(\App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab::class, key('physio-settings-categories'))
            </div>
        </div>
        </div>
    </div>
</x-filament::page>

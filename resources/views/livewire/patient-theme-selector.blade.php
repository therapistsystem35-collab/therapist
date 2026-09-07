<div
    class="patient-theme-selector"
    x-data="{
        theme: @entangle('currentTheme').live,
        open: false,
        labels: {
            colored: 'Colored',
            white: 'White',
            dark: 'Dark',
        },
        themeLabel() {
            return this.labels[this.theme] || 'Colored';
        },
        syncFromThemeManager() {
            this.theme = window.theralinkPatientTheme?.getTheme?.() || this.theme || 'colored';
        },
        apply(value) {
            this.theme = value;
            this.open = false;
            window.theralinkPatientTheme?.setTheme(value);
            $wire.setTheme(value);
        },
        revert(event) {
            this.theme = event.detail?.theme || 'colored';
            window.theralinkPatientTheme?.setTheme(this.theme);
        },
        init() {
            this.syncFromThemeManager();
            document.addEventListener('patient-theme-applied', () => this.syncFromThemeManager());
            document.addEventListener('livewire:navigated', () => this.syncFromThemeManager());
        },
    }"
    x-on:patient-theme-save-failed.window="revert($event)"
    aria-label="Panel theme"
    x-on:keydown.escape.window="open = false"
    x-on:click.outside="open = false"
>
    <span class="patient-theme-selector__label">Theme</span>

    <div class="patient-theme-selector__dropdown">
        <button
            type="button"
            class="patient-theme-selector__trigger"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="menu"
        >
            <span class="patient-theme-selector__trigger-label" x-text="themeLabel()"></span>
            <svg class="patient-theme-selector__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m6 9 6 6 6-6" />
            </svg>
        </button>

        <div
            class="patient-theme-selector__menu"
            x-show="open"
            x-transition.origin.bottom.right
            x-cloak
            role="menu"
        >
            @foreach ($themes as $theme)
                <button
                    type="button"
                    class="patient-theme-selector__menu-item"
                    x-bind:class="{ 'is-active': theme === @js($theme) }"
                    x-on:click="apply(@js($theme))"
                    role="menuitemradio"
                    x-bind:aria-checked="theme === @js($theme) ? 'true' : 'false'"
                >
                    <span class="patient-theme-selector__swatch patient-theme-selector__swatch--{{ $theme }}" aria-hidden="true"></span>
                    <span>{{ ucfirst($theme) }}</span>
                    <svg class="patient-theme-selector__check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M20 6 9 17l-5-5" />
                    </svg>
                </button>
            @endforeach
        </div>
    </div>
</div>

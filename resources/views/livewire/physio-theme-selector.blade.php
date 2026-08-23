<div
    class="physio-theme-selector"
    x-data="{
        theme: @entangle('currentTheme').live,
        syncFromThemeManager() {
            this.theme = window.theralinkPhysioTheme?.getTheme?.() || this.theme || 'colored';
        },
        apply(value) {
            this.theme = value;
            window.theralinkPhysioTheme?.setTheme(value);
            $wire.setTheme(value);
        },
        revert(event) {
            this.theme = event.detail?.theme || 'colored';
            window.theralinkPhysioTheme?.setTheme(this.theme);
        },
        init() {
            this.syncFromThemeManager();
            document.addEventListener('physio-theme-applied', () => this.syncFromThemeManager());
            document.addEventListener('livewire:navigated', () => this.syncFromThemeManager());
        },
    }"
    x-on:physio-theme-save-failed.window="revert($event)"
    role="group"
    aria-label="Panel theme"
>
    <span class="physio-theme-selector__label">Theme</span>

    <div class="physio-theme-selector__options">
        @foreach ($themes as $theme)
            <button
                type="button"
                class="physio-theme-selector__option"
                x-bind:class="{ 'is-active': theme === @js($theme) }"
                x-on:click="apply(@js($theme))"
                x-bind:aria-pressed="theme === @js($theme) ? 'true' : 'false'"
            >
                {{ ucfirst($theme) }}
            </button>
        @endforeach
    </div>
</div>

@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
    $allowedThemes = ['colored', 'white', 'dark'];
    $storedTheme = strtolower(trim((string) (auth()->user()?->therapistProfile?->panel_theme ?? 'colored')));
    $panelTheme = in_array($storedTheme, $allowedThemes, true) ? $storedTheme : 'colored';
@endphp
<script nonce="{{ $cspNonce }}" data-navigate-once>
    (function () {
        var allowedThemes = @json($allowedThemes);
        var initialTheme = @js($panelTheme);
        var navigateHandlerBound = false;

        function normalizeTheme(theme) {
            if (typeof theme !== 'string') {
                return 'colored';
            }

            var normalized = theme.trim().toLowerCase();

            return allowedThemes.indexOf(normalized) !== -1 ? normalized : 'colored';
        }

        function applyTheme(theme) {
            var normalized = normalizeTheme(theme);
            var root = document.documentElement;

            root.setAttribute('data-theme', normalized);
            root.style.colorScheme = normalized === 'dark' ? 'dark' : 'light';

            document.querySelectorAll('[data-physio-laralcn-shell]').forEach(function (shell) {
                shell.setAttribute('data-theme', normalized);
            });

            document.dispatchEvent(new CustomEvent('physio-theme-applied', {
                detail: { theme: normalized },
            }));

            return normalized;
        }

        function themeFromDom() {
            var shell = document.querySelector('[data-physio-laralcn-shell]');
            var shellTheme = shell ? shell.getAttribute('data-theme') : null;

            if (typeof shellTheme === 'string' && shellTheme.trim() !== '') {
                return shellTheme;
            }

            var rootTheme = document.documentElement.getAttribute('data-theme');

            if (typeof rootTheme === 'string' && rootTheme.trim() !== '') {
                return rootTheme;
            }

            return initialTheme;
        }

        function syncThemeFromDom() {
            window.theralinkPhysioTheme.currentTheme = applyTheme(themeFromDom());
        }

        window.theralinkPhysioTheme = {
            allowedThemes: allowedThemes.slice(),
            currentTheme: normalizeTheme(initialTheme),
            setTheme: function (theme) {
                this.currentTheme = applyTheme(theme);

                return this.currentTheme;
            },
            getTheme: function () {
                return this.currentTheme;
            },
            syncFromDom: syncThemeFromDom,
        };

        applyTheme(initialTheme);

        if (! navigateHandlerBound) {
            navigateHandlerBound = true;
            document.addEventListener('livewire:navigated', syncThemeFromDom);
        }
    })();
</script>

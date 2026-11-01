@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
    $allowedThemes = ['colored', 'white', 'dark', 'system', 'light'];
    $storedTheme = strtolower(trim((string) (auth()->user()?->patient?->panel_theme ?? 'colored')));
    $panelTheme = in_array($storedTheme, $allowedThemes, true) ? $storedTheme : 'colored';

    $lightThemeIconPath = public_path('Images/black icon.png');
    $darkThemeIconPath = public_path('Images/white icon.png');
    $lightThemeFaviconUrl = asset('Images/black icon.png').(is_file($lightThemeIconPath) ? '?v='.filemtime($lightThemeIconPath) : '');
    $darkThemeFaviconUrl = asset('Images/white icon.png').(is_file($darkThemeIconPath) ? '?v='.filemtime($darkThemeIconPath) : '');
@endphp
<script nonce="{{ $cspNonce }}" data-navigate-once>
    (function () {
        var allowedThemes = @json($allowedThemes);
        var initialTheme = @js($panelTheme);
        var faviconUrls = {
            light: @js($lightThemeFaviconUrl),
            dark: @js($darkThemeFaviconUrl),
        };
        var navigateHandlerBound = false;

        var preference = 'colored';
        var schemeQuery = window.matchMedia('(prefers-color-scheme: dark)');

        function normalizeTheme(theme) {
            if (typeof theme !== 'string') {
                return 'colored';
            }

            var normalized = theme.trim().toLowerCase();

            return allowedThemes.indexOf(normalized) !== -1 ? normalized : 'colored';
        }

        function preferenceFrom(theme) {
            var normalized = normalizeTheme(theme);

            if (normalized === 'white' || normalized === 'light') {
                return 'light';
            }

            if (normalized === 'dark' || normalized === 'system') {
                return normalized;
            }

            return 'colored';
        }

        function visualTheme(pref) {
            if (pref === 'system') {
                return schemeQuery.matches ? 'dark' : 'white';
            }

            if (pref === 'light') {
                return 'white';
            }

            if (pref === 'dark') {
                return 'dark';
            }

            return 'colored';
        }

        function applyFavicon(theme) {
            var href = normalizeTheme(theme) === 'white' ? faviconUrls.light : faviconUrls.dark;
            var links = document.querySelectorAll('link[rel="icon"], link[rel="shortcut icon"]');

            if (links.length === 0) {
                var link = document.createElement('link');
                link.rel = 'icon';
                link.href = href;
                document.head.appendChild(link);

                return;
            }

            links.forEach(function (link) {
                link.href = href;
            });
        }

        function applyTheme(theme) {
            var normalized = visualTheme(preferenceFrom(theme));
            var root = document.documentElement;

            root.setAttribute('data-theme', normalized);
            root.style.colorScheme = normalized === 'dark' ? 'dark' : 'light';

            document.querySelectorAll('[data-patient-laralcn-shell]').forEach(function (shell) {
                shell.setAttribute('data-theme', normalized);
            });

            applyFavicon(normalized);

            document.dispatchEvent(new CustomEvent('patient-theme-applied', {
                detail: { theme: normalized, preference: preference },
            }));

            return normalized;
        }

        function onSchemeChange() {
            if (preference === 'system') {
                window.theralinkPatientTheme.currentTheme = applyTheme('system');
            }
        }

        function themeFromDom() {
            var shell = document.querySelector('[data-patient-laralcn-shell]');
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
            window.theralinkPatientTheme.currentTheme = applyTheme(themeFromDom());
        }

        preference = preferenceFrom(initialTheme);

        window.theralinkPatientTheme = {
            allowedThemes: allowedThemes.slice(),
            currentTheme: visualTheme(preference),
            preference: preference,
            setTheme: function (theme) {
                preference = preferenceFrom(theme);
                this.preference = preference;
                this.currentTheme = applyTheme(theme);

                return this.currentTheme;
            },
            getTheme: function () {
                return this.currentTheme;
            },
            getPreference: function () {
                return this.preference;
            },
            syncFromDom: syncThemeFromDom,
        };

        applyTheme(initialTheme);

        if (typeof schemeQuery.addEventListener === 'function') {
            schemeQuery.addEventListener('change', onSchemeChange);
        } else if (typeof schemeQuery.addListener === 'function') {
            schemeQuery.addListener(onSchemeChange);
        }

        if (! navigateHandlerBound) {
            navigateHandlerBound = true;
            document.addEventListener('livewire:navigated', syncThemeFromDom);
        }
    })();
</script>

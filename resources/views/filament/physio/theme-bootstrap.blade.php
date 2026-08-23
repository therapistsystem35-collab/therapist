@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
    $allowedThemes = ['colored', 'white', 'dark'];
    $storedTheme = strtolower(trim((string) (auth()->user()?->therapistProfile?->panel_theme ?? 'colored')));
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

        function normalizeTheme(theme) {
            if (typeof theme !== 'string') {
                return 'colored';
            }

            var normalized = theme.trim().toLowerCase();

            return allowedThemes.indexOf(normalized) !== -1 ? normalized : 'colored';
        }

        function faviconUrlForTheme(theme) {
            return normalizeTheme(theme) === 'white' ? faviconUrls.light : faviconUrls.dark;
        }

        function applyFavicon(theme) {
            var href = faviconUrlForTheme(theme);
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
            var normalized = normalizeTheme(theme);
            var root = document.documentElement;

            root.setAttribute('data-theme', normalized);
            root.style.colorScheme = normalized === 'dark' ? 'dark' : 'light';

            document.querySelectorAll('[data-physio-laralcn-shell]').forEach(function (shell) {
                shell.setAttribute('data-theme', normalized);
            });

            applyFavicon(normalized);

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

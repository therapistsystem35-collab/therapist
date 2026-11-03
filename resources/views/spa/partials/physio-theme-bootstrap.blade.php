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
<style nonce="{{ $cspNonce }}">
    /*
     * Critical Physio theme tokens before Vite CSS.
     * Colored: sidebar only uses the brand gradient; header + body stay white.
     * White / dark: sidebar, header, and body share the surface.
     * Attribute selectors so runtime theme switches update vars (not PHP-only :root).
     */
    :root,
    html[data-theme='colored'] {
        --tl-panel-frame-gradient: linear-gradient(to bottom left, #4eae92 0%, color-mix(in srgb, #2080be 50%, #4eae92) 52%, #2080be 100%);
        --tl-panel-sidebar-bg: #2080be;
        --sidebar: #2080be;
        --sidebar-border: rgba(255, 255, 255, 0.18);
        --sidebar-foreground: #ffffff;
        --sidebar-primary: #ffffff;
        --sidebar-primary-foreground: #1a6b9e;
        --sidebar-accent: rgba(255, 255, 255, 0.12);
        --sidebar-accent-foreground: #ffffff;
        --sidebar-ring: #ffffff;
        --background: #ffffff;
    }

    html[data-theme='white'] {
        --tl-panel-frame-gradient: #ffffff;
        --tl-panel-sidebar-bg: #ffffff;
        --sidebar: #ffffff;
        --sidebar-border: #e5e7eb;
        --sidebar-foreground: #0f172a;
        --sidebar-primary: color-mix(in srgb, #1a6b9e 12%, #ffffff);
        --sidebar-primary-foreground: #1a6b9e;
        --sidebar-accent: color-mix(in srgb, #6b7280 12%, transparent);
        --sidebar-accent-foreground: #0f172a;
        --sidebar-ring: #1a6b9e;
        --background: #ffffff;
    }

    html[data-theme='dark'] {
        --tl-panel-frame-gradient: #111827;
        --tl-panel-sidebar-bg: #111827;
        --sidebar: #111827;
        --sidebar-border: rgba(255, 255, 255, 0.08);
        --sidebar-foreground: #f8fafc;
        --sidebar-primary: color-mix(in srgb, #2a7ac0 12%, #0f172a);
        --sidebar-primary-foreground: #2a7ac0;
        --sidebar-accent: color-mix(in srgb, #94a3b8 12%, transparent);
        --sidebar-accent-foreground: #f8fafc;
        --sidebar-ring: #2a7ac0;
        --background: #0f172a;
    }

    html[data-portal="physio"],
    body {
        background-color: var(--background, #ffffff) !important;
        color-scheme: light;
    }

    html[data-portal="physio"][data-theme='dark'],
    html[data-theme='dark'] body {
        color-scheme: dark;
    }

    /* Shell canvas = surface (header + main column). Never paint the brand gradient here. */
    [data-shell] {
        background: var(--background, #ffffff) !important;
    }

    /* Only the sidebar takes the colored / theme chrome. [data-sidebar="sidebar"] is the painted panel (desktop inner div, mobile sheet). */
    [data-sidebar="sidebar"],
    .laralcn-sidebar-panel__inner {
        background-color: var(--sidebar) !important;
        background-image: none !important;
        color: var(--sidebar-foreground);
        border-color: var(--sidebar-border) !important;
    }

    html[data-theme='colored'] [data-sidebar="sidebar"],
    html[data-theme='colored'] .laralcn-sidebar-panel__inner {
        background-image: var(--tl-panel-frame-gradient) !important;
        background-color: var(--sidebar) !important;
    }

    [data-shell-main],
    [data-shell-header] {
        background: var(--background, #ffffff) !important;
    }
</style>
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

            document.querySelectorAll('[data-shell]').forEach(function (shell) {
                shell.setAttribute('data-theme', normalized);
            });

            applyFavicon(normalized);

            document.dispatchEvent(new CustomEvent('physio-theme-applied', {
                detail: { theme: normalized },
            }));

            return normalized;
        }

        function themeFromDom() {
            var shell = document.querySelector('[data-shell]');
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

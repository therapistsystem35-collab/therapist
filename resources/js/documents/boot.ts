/**
 * Inline boot script of every host document (resources/js/documents/*.html).
 *
 * The documents plugin bundles this file into an IIFE and writes it into each template
 * in place of <!--app-boot-->. It runs before the Vite stylesheets are parsed, so the
 * critical styles it appends stay ahead of the panel sheet.
 */
import cssGate from './critical/css-gate.css?raw';
import physioThemeCss from './critical/physio-theme.css?raw';
import paletteCss from '../spa/styles/palette.css?raw';
import type { SpaConfig } from '../spa/lib/spaConfig';
import { PATIENT_PHONE_QUERY, patientVisualTheme } from '../spa/lib/theme/patientTheme';

type Favicons = { light: string; dark: string };

type BootData = {
    spa: SpaConfig;
    document: {
        portal: string;
        theme: string | null;
        favicons?: Favicons | null;
        loopbackRedirect?: boolean;
    };
};

declare global {
    interface Window {
        __theralinkCsp?: { nonce: string };
    }
}

const PANELS = ['admin', 'physio', 'patient'];

const nonce = (document.currentScript as HTMLScriptElement | null)?.nonce ?? '';
const data = JSON.parse(document.getElementById('app-bootstrap')?.textContent || '{}') as BootData;
const portal = data.document?.portal ?? '';
const initialTheme = data.document?.theme ?? 'colored';
const favicons: Favicons = data.document?.favicons ?? { light: '', dark: '' };

window.__theralinkCsp = { nonce };

// The server resolves the locale from tl_locale before the session starts, so its
// admin-to-English override never sees the admin user. The admin panel is English only.
if (portal === 'admin') {
    data.spa = { ...data.spa, locale: 'en', dir: 'ltr' };
    document.documentElement.lang = 'en';
    document.documentElement.dir = 'ltr';
}

window.__theralinkSpa = data.spa;

if (data.document?.loopbackRedirect && location.hostname === '127.0.0.1') {
    location.replace(location.href.replace('//127.0.0.1', '//localhost'));
}

if (portal === 'physio' || portal === 'admin') {
    appendStyle(paletteCss + physioThemeCss);
    bootPanelTheme(portal);
} else if (portal === 'patient') {
    bootPatientTheme();
}

if (PANELS.includes(portal)) {
    appendStyle(cssGate);
    bootCssGate();
}

function appendStyle(css: string): void {
    const style = document.createElement('style');
    style.nonce = nonce;
    style.textContent = css;
    document.head.appendChild(style);
}

function applyFavicon(href: string): void {
    const links = document.querySelectorAll<HTMLLinkElement>('link[rel="icon"], link[rel="shortcut icon"]');

    if (links.length === 0) {
        const link = document.createElement('link');
        link.rel = 'icon';
        link.href = href;
        document.head.appendChild(link);

        return;
    }

    links.forEach((link) => {
        link.href = href;
    });
}

function themeFromDom(fallback: string): string {
    const shell = document.querySelector('[data-shell]');
    const shellTheme = shell ? shell.getAttribute('data-theme') : null;

    if (typeof shellTheme === 'string' && shellTheme.trim() !== '') {
        return shellTheme;
    }

    const rootTheme = document.documentElement.getAttribute('data-theme');

    if (typeof rootTheme === 'string' && rootTheme.trim() !== '') {
        return rootTheme;
    }

    return fallback;
}

function paintTheme(theme: string): void {
    const root = document.documentElement;

    root.setAttribute('data-theme', theme);
    root.style.colorScheme = theme === 'dark' ? 'dark' : 'light';

    document.querySelectorAll('[data-shell]').forEach((shell) => {
        shell.setAttribute('data-theme', theme);
    });

    const favicon = theme === 'white' ? favicons.light : favicons.dark;

    if (favicon !== '') {
        applyFavicon(favicon);
    }
}

/** Physio and Admin: colored | white | dark, exposed as window.theralinkPhysioTheme / window.theralinkAdminTheme. */
function bootPanelTheme(panel: 'physio' | 'admin'): void {
    const allowedThemes = ['colored', 'white', 'dark'];

    function normalizeTheme(theme: unknown): string {
        if (typeof theme !== 'string') {
            return 'colored';
        }

        const normalized = theme.trim().toLowerCase();

        return allowedThemes.indexOf(normalized) !== -1 ? normalized : 'colored';
    }

    function applyTheme(theme: unknown): string {
        const normalized = normalizeTheme(theme);

        paintTheme(normalized);

        document.dispatchEvent(new CustomEvent(`${panel}-theme-applied`, {
            detail: { theme: normalized },
        }));

        return normalized;
    }

    const manager = {
        allowedThemes: allowedThemes.slice(),
        currentTheme: normalizeTheme(initialTheme),
        setTheme(theme: string): string {
            this.currentTheme = applyTheme(theme);

            return this.currentTheme;
        },
        getTheme(): string {
            return this.currentTheme;
        },
        syncFromDom(): void {
            manager.currentTheme = applyTheme(themeFromDom(initialTheme));
        },
    };

    if (panel === 'admin') {
        window.theralinkAdminTheme = manager;
    } else {
        window.theralinkPhysioTheme = manager;
    }

    applyTheme(initialTheme);
}

function bootPatientTheme(): void {
    const allowedThemes = ['colored', 'white', 'dark', 'system', 'light'];
    const schemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
    const phoneQuery = window.matchMedia(PATIENT_PHONE_QUERY);
    let preference = 'colored';

    function normalizeTheme(theme: unknown): string {
        if (typeof theme !== 'string') {
            return 'colored';
        }

        const normalized = theme.trim().toLowerCase();

        return allowedThemes.indexOf(normalized) !== -1 ? normalized : 'colored';
    }

    function preferenceFrom(theme: unknown): string {
        const normalized = normalizeTheme(theme);

        if (normalized === 'white' || normalized === 'light') {
            return 'light';
        }

        if (normalized === 'dark' || normalized === 'system') {
            return normalized;
        }

        return 'colored';
    }

    function visualTheme(pref: string): string {
        return patientVisualTheme(pref, phoneQuery.matches, schemeQuery.matches);
    }

    function applyTheme(theme: unknown): string {
        const normalized = visualTheme(preferenceFrom(theme));

        paintTheme(normalized);

        document.dispatchEvent(new CustomEvent('patient-theme-applied', {
            detail: { theme: normalized, preference },
        }));

        return normalized;
    }

    preference = preferenceFrom(initialTheme);

    const manager = {
        allowedThemes: allowedThemes.slice(),
        currentTheme: visualTheme(preference),
        preference,
        setTheme(theme: string): string {
            preference = preferenceFrom(theme);
            this.preference = preference;
            this.currentTheme = applyTheme(theme);

            return this.currentTheme;
        },
        getTheme(): string {
            return this.currentTheme;
        },
        getPreference(): string {
            return this.preference;
        },
        syncFromDom(): void {
            manager.currentTheme = applyTheme(themeFromDom(initialTheme));
        },
    };

    window.theralinkPatientTheme = manager;

    applyTheme(initialTheme);

    const onMediaChange = (): void => {
        if (manager.currentTheme !== visualTheme(preference)) {
            manager.currentTheme = applyTheme(preference);
        }
    };

    for (const query of [schemeQuery, phoneQuery]) {
        if (typeof query.addEventListener === 'function') {
            query.addEventListener('change', onMediaChange);
        } else if (typeof query.addListener === 'function') {
            query.addListener(onMediaChange);
        }
    }
}

function bootCssGate(): void {
    document.documentElement.classList.add('tl-css-pending');
    window.setTimeout(() => {
        if (!document.documentElement.classList.contains('tl-css-pending')) {
            return;
        }

        document.documentElement.classList.remove('tl-css-pending');

        const gate = document.getElementById('tl-css-gate');
        if (gate) {
            gate.classList.remove('is-active', 'is-leaving');
            gate.setAttribute('aria-busy', 'false');
        }
    }, 4000);
}

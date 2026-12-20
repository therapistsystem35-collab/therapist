import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';
import { describe, expect, it } from 'vitest';

/**
 * The host template: `npm run build` writes bootstrap/ssr/documents/document.html with boot.ts
 * inlined. App\Core\Spa\SpaDocument fills the rest for every host.
 */
const builtPath = fileURLToPath(new URL('../../../bootstrap/ssr/documents/document.html', import.meta.url));

type Boot = {
    spa: Record<string, unknown>;
    document: { portal: string; theme: string | null; favicons?: { light: string; dark: string } | null; loopbackRedirect?: boolean };
};

type ThemeWindow = Window & {
    __theralinkSpa?: Record<string, unknown>;
    theralinkPhysioTheme?: { setTheme: (theme: string) => string; getTheme: () => string };
    theralinkAdminTheme?: { setTheme: (theme: string) => string; getTheme: () => string };
    theralinkPatientTheme?: { setTheme: (theme: string) => string; getTheme: () => string; getPreference: () => string };
};

function styles(window: ThemeWindow): string {
    return Array.from(window.document.querySelectorAll('style'), (style) => style.textContent ?? '').join('\n');
}

function built(): string {
    return readFileSync(builtPath, 'utf8');
}

/** The same fill SpaDocument does, minus the Vite tags. */
function load(boot: Boot, prefersDark = false, phone = false): ThemeWindow {
    const json = JSON.stringify(boot).replace(/</g, '\\u003C').replace(/>/g, '\\u003E');
    const attributes = `lang="en" data-portal="${boot.document.portal}"${boot.document.theme ? ` data-theme="${boot.document.theme}"` : ''}`;
    const html = built()
        .replace('<!--app-html-attrs-->', attributes)
        .replace('<!--app-body-attrs-->', '')
        .replace('<!--app-head-->', '<link rel="icon" href="/favicon.ico">')
        .replace('<!--app-data-->', json);

    const dom = new JSDOM(html, {
        url: 'https://app.test/',
        runScripts: 'dangerously',
        beforeParse(window) {
            Object.defineProperty(window, 'matchMedia', {
                value: (query: string) => ({
                    matches: query === '(prefers-color-scheme: dark)' ? prefersDark : phone,
                    addEventListener: () => undefined,
                    addListener: () => undefined,
                }),
            });
        },
    });

    return dom.window as unknown as ThemeWindow;
}

const sitePath = fileURLToPath(new URL('../../../bootstrap/ssr/documents/site.html', import.meta.url));

const favicons = { light: '/Images/black icon.png', dark: '/Images/white icon.png' };

describe('host documents', () => {
    it('document.html is built with boot.ts inlined and keeps the PHP placeholders', () => {
        expect(existsSync(builtPath)).toBe(true);

        const html = built();

        expect(html).not.toContain('<!--app-boot-->');
        expect(html).toContain('__theralinkSpa');

        for (const placeholder of ['<!--app-html-attrs-->', '<!--app-body-attrs-->', '<!--app-head-->', '<!--app-data-->']) {
            expect(html).toContain(placeholder);
        }
    });

    it('boots the physio theme, its critical styles and the css gate', () => {
        const window = load({ spa: { panel: 'physio' }, document: { portal: 'physio', theme: 'dark', favicons } });
        const root = window.document.documentElement;

        expect(window.__theralinkSpa).toEqual({ panel: 'physio' });
        expect(root.getAttribute('data-theme')).toBe('dark');
        expect(root.classList.contains('tl-css-pending')).toBe(true);
        expect(styles(window)).toContain('--tl-panel-frame-gradient');
        expect(styles(window)).toContain('tl-page-loader');
        expect(window.theralinkPhysioTheme?.getTheme()).toBe('dark');

        expect(window.theralinkPhysioTheme?.setTheme('white')).toBe('white');
        expect(root.getAttribute('data-theme')).toBe('white');
        expect(window.document.querySelector('link[rel="icon"]')?.getAttribute('href')).toBe(favicons.light);
    });

    it('boots the patient theme from a system preference', () => {
        const window = load({ spa: { panel: 'patient' }, document: { portal: 'patient', theme: 'system', favicons } }, true);

        expect(window.document.documentElement.getAttribute('data-theme')).toBe('dark');
        expect(window.theralinkPatientTheme?.getPreference()).toBe('system');
        expect(styles(window)).not.toContain('--tl-panel-frame-gradient');
        expect(window.theralinkPhysioTheme).toBeUndefined();
    });

    it('paints a saved Colored theme as White only on patient phones', () => {
        const boot = { spa: { panel: 'patient' }, document: { portal: 'patient', theme: 'colored' } };
        const mobile = load(boot, false, true);
        expect(mobile.document.documentElement.getAttribute('data-theme')).toBe('white');
        expect(mobile.theralinkPatientTheme?.getPreference()).toBe('colored');
        expect(mobile.theralinkPatientTheme?.setTheme('dark')).toBe('dark');
        expect(mobile.theralinkPatientTheme?.setTheme('light')).toBe('white');
        expect(load(boot).theralinkPatientTheme?.getTheme()).toBe('colored');
    });

    it('boots the admin theme without touching the favicon', () => {
        const window = load({ spa: { panel: 'admin' }, document: { portal: 'admin', theme: 'dark' } });
        const root = window.document.documentElement;
        const favicon = window.document.querySelector('link[rel="icon"]')?.getAttribute('href') ?? null;

        expect(root.getAttribute('data-theme')).toBe('dark');
        expect(root.classList.contains('tl-css-pending')).toBe(true);
        expect(styles(window)).toContain('--tl-panel-frame-gradient');
        expect(window.theralinkAdminTheme?.setTheme('colored')).toBe('colored');
        expect(root.getAttribute('data-theme')).toBe('colored');
        expect(window.document.querySelector('link[rel="icon"]')?.getAttribute('href') ?? null).toBe(favicon);
        expect(window.theralinkPhysioTheme).toBeUndefined();
        expect(window.theralinkPatientTheme).toBeUndefined();
    });

    it('sets only the spa config on the auth document', () => {
        const window = load({ spa: { panel: null, login: { error: '</script>' } }, document: { portal: 'auth', theme: null, loopbackRedirect: true } });

        expect(window.__theralinkSpa).toEqual({ panel: null, login: { error: '</script>' } });
        expect(window.document.documentElement.classList.contains('tl-css-pending')).toBe(false);
        expect(styles(window)).not.toContain('tl-page-loader');
    });
});

describe('site host document', () => {
    it('site.html is built with the site placeholders and no script, bootstrap JSON or React root', () => {
        expect(existsSync(sitePath)).toBe(true);

        const html = readFileSync(sitePath, 'utf8');

        for (const placeholder of ['<!--site-html-attrs-->', '<!--site-head-->', '<!--site-body-attrs-->', '<!--site-body-->']) {
            expect(html).toContain(placeholder);
        }
        expect(html).not.toContain('<script');
        expect(html).not.toContain('app-bootstrap');
        expect(html).not.toContain('id="root"');
        expect(html).not.toContain('<meta');
    });
});

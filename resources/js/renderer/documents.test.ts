import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';
import { describe, expect, it } from 'vitest';

/**
 * Host documents (8-react-only-frontend-plan.md S2): `npm run build` writes
 * bootstrap/ssr/documents/*.html with boot.ts inlined. App\Core\Spa\SpaDocument fills the rest.
 */
const DOCUMENTS = ['app', 'auth', 'booking', 'public', 'site'];
const builtDir = fileURLToPath(new URL('../../../bootstrap/ssr/documents/', import.meta.url));

type Boot = {
    spa: Record<string, unknown>;
    document: { portal: string; theme: string | null; favicons?: { light: string; dark: string } | null; loopbackRedirect?: boolean };
};

type ThemeWindow = Window & {
    __theralinkSpa?: Record<string, unknown>;
    theralinkPhysioTheme?: { setTheme: (theme: string) => string; getTheme: () => string };
    theralinkPatientTheme?: { setTheme: (theme: string) => string; getTheme: () => string; getPreference: () => string };
};

function styles(window: ThemeWindow): string {
    return Array.from(window.document.querySelectorAll('style'), (style) => style.textContent ?? '').join('\n');
}

function built(name: string): string {
    return readFileSync(`${builtDir}${name}.html`, 'utf8');
}

/** The same fill SpaDocument does, minus the Vite tags. */
function load(name: string, boot: Boot, prefersDark = false): ThemeWindow {
    const json = JSON.stringify(boot).replace(/</g, '\\u003C').replace(/>/g, '\\u003E');
    const attributes = `lang="en" data-portal="${boot.document.portal}"${boot.document.theme ? ` data-theme="${boot.document.theme}"` : ''}`;
    const html = built(name)
        .replace('<!--app-html-attrs-->', attributes)
        .replace('<!--app-body-attrs-->', '')
        .replace('<!--app-head-->', '<link rel="icon" href="/favicon.ico">')
        .replace('<!--app-data-->', json)
        .replace('<!--app-body-->', '');

    const dom = new JSDOM(html, {
        url: 'https://app.test/',
        runScripts: 'dangerously',
        beforeParse(window) {
            Object.defineProperty(window, 'matchMedia', {
                value: () => ({ matches: prefersDark, addEventListener: () => undefined, addListener: () => undefined }),
            });
        },
    });

    return dom.window as unknown as ThemeWindow;
}

const favicons = { light: '/Images/black icon.png', dark: '/Images/white icon.png' };

describe('host documents', () => {
    it.each(DOCUMENTS)('%s.html is built with boot.ts inlined and keeps the PHP placeholders', (name) => {
        expect(existsSync(`${builtDir}${name}.html`)).toBe(true);

        const html = built(name);

        expect(html).not.toContain('<!--app-boot-->');
        expect(html).toContain('__theralinkSpa');

        for (const placeholder of ['<!--app-html-attrs-->', '<!--app-body-attrs-->', '<!--app-head-->', '<!--app-data-->', '<!--app-body-->']) {
            expect(html).toContain(placeholder);
        }
    });

    it('boots the physio theme, its critical styles and the css gate', () => {
        const window = load('app', { spa: { panel: 'physio' }, document: { portal: 'physio', theme: 'dark', favicons } });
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
        const window = load('app', { spa: { panel: 'patient' }, document: { portal: 'patient', theme: 'system', favicons } }, true);

        expect(window.document.documentElement.getAttribute('data-theme')).toBe('dark');
        expect(window.theralinkPatientTheme?.getPreference()).toBe('system');
        expect(styles(window)).not.toContain('--tl-panel-frame-gradient');
        expect(window.theralinkPhysioTheme).toBeUndefined();
    });

    it('boots the admin panel with the css gate only', () => {
        const window = load('app', { spa: { panel: 'admin' }, document: { portal: 'admin', theme: 'light' } });

        expect(window.document.documentElement.getAttribute('data-theme')).toBe('light');
        expect(window.document.documentElement.classList.contains('tl-css-pending')).toBe(true);
        expect(window.theralinkPhysioTheme).toBeUndefined();
        expect(window.theralinkPatientTheme).toBeUndefined();
    });

    it('sets only the spa config on the auth document', () => {
        const window = load('auth', { spa: { panel: null, login: { error: '</script>' } }, document: { portal: 'auth', theme: null, loopbackRedirect: true } });

        expect(window.__theralinkSpa).toEqual({ panel: null, login: { error: '</script>' } });
        expect(window.document.documentElement.classList.contains('tl-css-pending')).toBe(false);
        expect(styles(window)).not.toContain('tl-page-loader');
    });
});

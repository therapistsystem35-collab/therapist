import type { ComponentType } from 'react';
import type { ZodType } from 'zod';

export type Locale = 'en' | 'ar';

export type Direction = 'ltr' | 'rtl';

/** The three POST endpoints. */
export type RenderKind = 'page' | 'mail' | 'pdf';

export interface PdfOptions {
    landscape?: boolean;
    /** Chromium header/footer HTML (its own tiny document: inline styles only, no web fonts). */
    headerTemplate?: string;
    footerTemplate?: string;
    margin?: { top?: string; right?: string; bottom?: string; left?: string };
}

export interface RegistryEntry<P extends object = object> {
    component: ComponentType<P>;
    /** Props are parsed with this before rendering; a failure is a 422. */
    schema: ZodType<P>;
    /** Props the contract tests and the /_dev previews render with. */
    fixture: P;
    /** Prerendered at build time (S4.2) instead of on request. */
    static?: boolean;
    /** Static pages: the locales to prerender (default both). */
    locales?: Locale[];
    /**
     * Static pages: the props the build renders with (default `fixture`). There is no
     * Laravel at build time, so links are root-relative (`/en/contact`).
     */
    staticProps?: (locale: Locale) => P;
    /**
     * Static pages: the file under public/build, without `.html`
     * (default `site/{locale}/{name}`). Track D sets `errors/{code}`.
     */
    output?: (locale: Locale) => string;
    /**
     * Static pages: `false` writes plain HTML with no script and the CSS inlined
     * (the 500/502/503 pages nginx serves when PHP is down). Default true.
     */
    hydrate?: boolean;
    /**
     * Page templates: translation groups the browser loads before hydrating.
     * Default `['site', <registry file>]`.
     */
    groups?: string[];
    /** Required for mail templates. */
    subject?: (props: P, locale: Locale) => string;
    /** Print templates only. */
    pdf?: (props: P) => PdfOptions;
}

/** Entries differ in props; each one is checked by its own schema at runtime. */
export type AnyRegistryEntry = RegistryEntry<any>;

export type Registry = Record<string, AnyRegistryEntry>;

/** Keeps the props type of one entry while it goes into a `Registry` map. */
export function defineEntry<P extends object>(entry: RegistryEntry<P>): AnyRegistryEntry {
    return entry;
}

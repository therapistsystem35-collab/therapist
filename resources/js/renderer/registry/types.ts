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

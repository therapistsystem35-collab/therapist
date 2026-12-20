import type { Numerals, Replace, Translator } from './translator';

let active: Translator | null = null;

/** Called by I18nProvider whenever its translator changes (one provider per document). */
export function setActiveTranslator(translator: Translator): void {
  active = translator;
}

let activeNumerals: Numerals = 'arab';

/** Called by I18nProvider with the panel's Arabic digit style, for helpers that format outside React. */
export function setActiveNumerals(numerals: Numerals): void {
  activeNumerals = numerals;
}

export function getActiveNumerals(): Numerals {
  return activeNumerals;
}

/**
 * `t()` outside the hook, for render code that is not a component body (helpers, column
 * definitions, render props). Reads the provider's current translator, so the groups it needs
 * must be loaded before the first render (main.tsx preloads the portal's groups).
 */
export function t(key: string, replace?: Replace): string {
  return active === null ? key : active.t(key, replace);
}

export function tChoice(key: string, count: number, replace?: Replace): string {
  return active === null ? key : active.tChoice(key, count, replace);
}

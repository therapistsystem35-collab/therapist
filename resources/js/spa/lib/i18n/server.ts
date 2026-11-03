import type { Catalog, Locale, Messages } from './translator';

/**
 * Every group, bundled eagerly: for the renderer (SSR pages, mail, print) only.
 * Never import this from the browser app; it would ship every locale's copy.
 */
const modules = import.meta.glob<{ default: Messages }>('../../../generated/i18n/*/*.json', { eager: true });

export function fullCatalog(locale: Locale): Catalog {
  const prefix = `../../../generated/i18n/${locale}/`;
  const catalog: Catalog = {};

  for (const [path, module] of Object.entries(modules)) {
    if (path.startsWith(prefix)) {
      catalog[path.slice(prefix.length, -'.json'.length)] = module.default;
    }
  }

  return catalog;
}

import type { Catalog, Locale, Messages } from './translator';

type JsonModule = { default: Messages };

/**
 * Browser loading of the JSON `npm run i18n:build` writes (resources/js/generated/i18n, git-ignored).
 * `kit` (the app kit's own labels) ships with the entry; the groups below are lazy chunks, so a
 * shell never downloads marketing or blog copy. Only groups the browser reads get a chunk: the
 * rest (mail, print, …) stay server-side until a React page needs one; add it here then.
 */
const kitModules = import.meta.glob<JsonModule>('../../../generated/i18n/*/kit.json', { eager: true });

/**
 * lang/fr/{admin,patient,dev}.php return the English file (those portals stay English), so their French chunks
 * would be byte-for-byte copies of the English ones: they are left out and French reads the English chunk.
 */
const ENGLISH_ONLY_GROUPS: Partial<Record<Locale, readonly string[]>> = { fr: ['admin', 'patient', 'dev'] };

const lazyModules = import.meta.glob<JsonModule>([
  '../../../generated/i18n/*/{site,marketing,blog,portal,admin,physio,patient,account,dev,booking,turnstile}.json',
  '!../../../generated/i18n/fr/{admin,patient,dev}.json',
]);

/** The groups a document's pages read, loaded before the SPA first renders (main.tsx). */
export function documentGroups(panel: string | null, pathname: string): string[] {
  const groups = ['portal', 'account'];
  if (panel === 'admin' || panel === 'physio' || panel === 'patient') {
    groups.push(panel);
  }

  return pathname.startsWith('/_components') ? [...groups, 'dev'] : groups;
}

function modulePath(locale: Locale, group: string): string {
  return `../../../generated/i18n/${locale}/${group}.json`;
}

export function kitCatalog(locale: Locale): Catalog {
  const module = kitModules[modulePath(locale, 'kit')];

  return module ? { kit: module.default } : {};
}

export async function loadGroups(locale: Locale, groups: readonly string[]): Promise<Catalog> {
  const entries = await Promise.all(
    groups.map(async (group): Promise<[string, Messages]> => {
      const source = ENGLISH_ONLY_GROUPS[locale]?.includes(group) ? 'en' : locale;
      const load = lazyModules[modulePath(source, group)];
      if (load === undefined) {
        throw new Error(`Unknown translation group "${group}" for "${locale}". Is it in lang/${locale}/${group}.php, and did npm run i18n:build run?`);
      }

      return [group, (await load()).default];
    }),
  );

  return Object.fromEntries(entries);
}

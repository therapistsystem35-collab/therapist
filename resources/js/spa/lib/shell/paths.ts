import { spaConfig } from '../spaConfig';

/**
 * Path helpers shared by the shells. The SPA runs under `basename` (/next) during the preview; the
 * shell API returns the Filament paths (/physio-dashboard/…), which React URLs mirror exactly.
 *
 * A path is "migrated" when it is listed in lib/navigation/migratedPages.ts (plan Phase 1.5).
 */
export { isMigrated } from '../navigation/PanelLink';

/** location.pathname without the SPA basename → the Filament path. */
export function filamentPath(pathname: string): string {
  const base = spaConfig().basename.replace(/\/+$/, '');
  const stripped = base !== '' && pathname.startsWith(base) ? pathname.slice(base.length) : pathname;
  return stripped === '' ? '/' : stripped;
}

/**
 * Laravel's request()->is() / Str::is(): `*` matches anything (including `/`), the rest is literal.
 * Trailing slashes are ignored on both sides.
 */
export function pathMatches(pattern: string, path: string): boolean {
  const normalize = (value: string) => (value.length > 1 ? value.replace(/\/+$/, '') : value);
  const escaped = normalize(pattern)
    .split('*')
    .map((part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&'))
    .join('.*');
  return new RegExp(`^${escaped}$`).test(normalize(path));
}

export function isActivePath(activePaths: string[], currentPath: string): boolean {
  return activePaths.some((pattern) => pathMatches(pattern, currentPath));
}

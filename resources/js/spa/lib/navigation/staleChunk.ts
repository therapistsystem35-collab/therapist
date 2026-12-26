/**
 * A deploy replaces the hashed chunks, so a tab opened before it fails to import the next lazy page.
 * One reload fetches the new entry; a second failure within RELOAD_WINDOW_MS is a real outage and
 * goes to the route error screen instead of reloading forever.
 */
const RELOAD_KEY = 'tl:stale-chunk-reload-at';
const RELOAD_WINDOW_MS = 10_000;

const CHUNK_ERROR =
  /Failed to fetch dynamically imported module|error loading dynamically imported module|Importing a module script failed|Unable to preload CSS|Loading (CSS )?chunk \S+ failed/i;

export function isChunkLoadError(error: unknown): boolean {
  return error instanceof Error && CHUNK_ERROR.test(error.message);
}

/** Reloads the page unless it already did so within the last few seconds. True when it reloads. */
export function reloadForNewDeploy(
  storage?: Pick<Storage, 'getItem' | 'setItem'>,
  now: number = Date.now(),
  reload: () => void = () => window.location.reload(),
): boolean {
  try {
    const store = storage ?? window.sessionStorage;
    const last = Number(store.getItem(RELOAD_KEY) ?? 0);
    if (now - last < RELOAD_WINDOW_MS) {
      return false;
    }
    store.setItem(RELOAD_KEY, String(now));
  } catch {
    // Storage blocked (private mode): without the loop guard, do not reload.
    return false;
  }

  reload();

  return true;
}

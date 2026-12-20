/**
 * Short-lived UI prefs in localStorage (e.g. the last Income Statement tab).
 * Keys live under `physio.session.*`, expire after the TTL, and are wiped on logout
 * (manual sign-out, session timeout → login).
 */

const PREFIX = 'physio.session.';
const DAY_MS = 24 * 60 * 60 * 1000;

type Entry = { value: string; expiresAt: number };

function storageKey(key: string): string {
  return `${PREFIX}${key}`;
}

function readEntry(key: string): Entry | null {
  try {
    const raw = window.localStorage.getItem(storageKey(key));
    if (raw === null) {
      return null;
    }
    const parsed = JSON.parse(raw) as Entry;
    if (typeof parsed?.value !== 'string' || typeof parsed?.expiresAt !== 'number') {
      window.localStorage.removeItem(storageKey(key));
      return null;
    }
    if (parsed.expiresAt <= Date.now()) {
      window.localStorage.removeItem(storageKey(key));
      return null;
    }
    return parsed;
  } catch {
    return null;
  }
}

/** Read a session pref, or null when missing, malformed, or past its TTL. */
export function readSessionPref(key: string, allowed?: readonly string[]): string | null {
  const entry = readEntry(key);
  if (entry === null) {
    return null;
  }
  if (allowed !== undefined && !allowed.includes(entry.value)) {
    return null;
  }
  return entry.value;
}

/** Remember a session pref. Default life is one day. */
export function writeSessionPref(key: string, value: string, ttlMs: number = DAY_MS): void {
  try {
    const entry: Entry = { value, expiresAt: Date.now() + ttlMs };
    window.localStorage.setItem(storageKey(key), JSON.stringify(entry));
  } catch {
    // private mode / blocked storage
  }
}

/** Drop every `physio.session.*` pref (logout / session expiry). */
export function clearSessionUiPrefs(): void {
  try {
    const keys: string[] = [];
    for (let index = 0; index < window.localStorage.length; index += 1) {
      const key = window.localStorage.key(index);
      if (key !== null && key.startsWith(PREFIX)) {
        keys.push(key);
      }
    }
    for (const key of keys) {
      window.localStorage.removeItem(key);
    }
  } catch {
    // private mode / blocked storage
  }
}

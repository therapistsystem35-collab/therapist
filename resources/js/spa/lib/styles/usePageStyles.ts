import { useEffect, useState } from 'react';

/**
 * Stylesheets for the auth host (resources/views/spa-auth.blade.php).
 *
 * Panel pages do not use this. Their CSS is the panel import list
 * (resources/js/spa/styles/{admin,physio,patient}.css), linked by the panel host.
 * Auth screens still insert /public files before the page slot, and this hook removes
 * them when the screen unmounts.
 *
 *   const ready = usePageStyles({ page: ['css/login.css'] });
 *
 * Paths are relative to /public (no leading slash).
 * Returns true once every stylesheet has loaded (or failed), so the screen can hide its loader.
 */

type Slot = 'page';

type Entry = {
  el: HTMLLinkElement;
  count: number;
  loaded: Promise<void>;
  removeTimer: number | undefined;
};

const entries = new Map<string, Entry>();

function slotMarker(slot: Slot): Element | null {
  return document.head.querySelector(`meta[name="tl-css-slot"][content="${slot}"]`);
}

function hrefFor(path: string): string {
  return `/${path.replace(/^\/+/, '')}?v=${__TL_BUILD_ID__}`;
}

function acquire(path: string): Entry {
  const existing = entries.get(path);

  if (existing) {
    window.clearTimeout(existing.removeTimer);
    existing.removeTimer = undefined;
    existing.count += 1;

    return existing;
  }

  const el = document.createElement('link');
  el.rel = 'stylesheet';
  el.href = hrefFor(path);
  el.dataset.tlPageCss = path;

  const loaded = new Promise<void>((resolve) => {
    el.addEventListener('load', () => resolve(), { once: true });
    el.addEventListener('error', () => resolve(), { once: true });
  });

  const entry: Entry = { el, count: 1, loaded, removeTimer: undefined };
  entries.set(path, entry);

  return entry;
}

function release(path: string): void {
  const entry = entries.get(path);

  if (!entry) {
    return;
  }

  entry.count -= 1;

  if (entry.count > 0) {
    return;
  }

  // Deferred, so a file shared with the next page (same commit) is kept instead of re-fetched.
  entry.removeTimer = window.setTimeout(() => {
    if (entry.count <= 0) {
      entry.el.remove();
      entries.delete(path);
    }
  }, 0);
}

/** Moves (or inserts) the links right before the slot marker, in list order. */
function place(paths: string[], slot: Slot): void {
  const marker = slotMarker(slot);

  if (!marker?.parentNode) {
    if (paths.length > 0) {
      console.error(`[usePageStyles] missing <meta name="tl-css-slot" content="${slot}"> in the host view`);
    }

    return;
  }

  for (const path of paths) {
    const entry = entries.get(path);

    if (entry) {
      marker.parentNode.insertBefore(entry.el, marker);
    }
  }
}

export function usePageStyles({ page = [] }: { page?: string[] }): boolean {
  const key = JSON.stringify(page);
  const [readyKey, setReadyKey] = useState<string | null>(null);

  useEffect(() => {
    const pagePaths = JSON.parse(key) as string[];
    const acquired = pagePaths.map(acquire);

    place(pagePaths, 'page');

    let active = true;

    void Promise.all(acquired.map((e) => e.loaded)).then(() => {
      if (active) {
        setReadyKey(key);
      }
    });

    return () => {
      active = false;
      pagePaths.forEach(release);
    };
  }, [key]);

  return readyKey === key;
}

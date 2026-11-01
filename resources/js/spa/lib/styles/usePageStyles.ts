import { useEffect, useState } from 'react';

/**
 * Page-scoped CSS for the SPA (migration Phase 1.3).
 *
 * Today each Filament page loads only its own CSS, in this <head> order:
 *   base (Filament) → PAGE CSS → panel list → REGISTRY BUNDLES
 * Vite route-chunk CSS would always land at the end of <head> and stay loaded after leaving the
 * page (order change + leaks between pages). Instead, this hook inserts plain <link>s to the
 * same /public files at the two slots the host view renders
 * (resources/views/spa/partials/head-styles.blade.php):
 *   <meta name="tl-css-slot" content="page">     ← `page` files go right before this
 *   <meta name="tl-css-slot" content="bundles">  ← `bundles` files go right before this
 * and removes them when the page unmounts, so only the current page's CSS is loaded.
 *
 * Usage in a page module:
 *   const ready = usePageStyles({
 *     page: ['css/filament/Physio/Pages/patients.css'],   // the page's @push('styles') files, in order
 *     bundles: physioBundleStyles('PatientsList'),         // lib/styles/registry.ts
 *   });
 *
 * Paths are relative to /public (no leading slash), exactly as in the Blade/registries.
 * Returns true once every stylesheet has loaded (or failed), so the page can hold its loader.
 */

type Slot = 'page' | 'bundles';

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

export function usePageStyles({ page = [], bundles = [] }: { page?: string[]; bundles?: string[] }): boolean {
  const key = JSON.stringify([page, bundles]);
  const [readyKey, setReadyKey] = useState<string | null>(null);

  useEffect(() => {
    const [pagePaths, bundlePaths] = JSON.parse(key) as [string[], string[]];
    const all = [...pagePaths, ...bundlePaths];
    const acquired = all.map(acquire);

    place(pagePaths, 'page');
    place(bundlePaths, 'bundles');

    let active = true;

    void Promise.all(acquired.map((e) => e.loaded)).then(() => {
      if (active) {
        setReadyKey(key);
      }
    });

    return () => {
      active = false;
      all.forEach(release);
    };
  }, [key]);

  return readyKey === key;
}

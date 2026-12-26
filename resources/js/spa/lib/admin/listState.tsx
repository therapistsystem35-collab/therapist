import { createContext, useContext, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';

// Keep searches in memory only, scoped to this signed-in shell and browser history entry.
type Entry = Map<string, unknown>;
const History = createContext<Map<string, Entry> | null>(null);

export function AdminListHistory({ children }: { children: ReactNode }) {
  const [entries] = useState(() => new Map<string, Entry>());
  return <History.Provider value={entries}>{children}</History.Provider>;
}

export function useListState<T>(field: string, initial: T) {
  const entries = useContext(History);
  const { key } = useLocation();
  const state = useState<T>(() => (entries?.get(key)?.get(field) as T | undefined) ?? initial);
  const [value] = state;

  useLayoutEffect(() => {
    if (!entries) return;
    const entry = entries.get(key) ?? new Map<string, unknown>();
    entry.set(field, value);
    entries.set(key, entry);
    if (entries.size > 30) entries.delete(entries.keys().next().value!);
  }, [entries, field, key, value]);

  return state;
}

/** Restore the directory and its scrollable table on Back. Tab and edit changes stay in place. */
export function AdminScrollPosition() {
  const entries = useContext(History);
  const { key, pathname, hash } = useLocation();
  const previous = useRef('');
  useLayoutEffect(() => {
    const body = document.querySelector<HTMLElement>('[data-shell-body]');
    if (!entries || !body) return;
    const entry = entries.get(key);
    const changed = previous.current !== pathname;
    previous.current = pathname;
    if (changed && !hash) {
      body.scrollTop = Number(entry?.get('scroll') ?? 0);
      body.querySelectorAll<HTMLElement>('[data-slot="table-container"]').forEach((table, index) => {
        table.scrollTop = Number(entry?.get(`table-${index}`) ?? 0);
      });
    }
    const remember = (event: Event) => {
      const current = entries.get(key);
      if (!current) return;
      if (event.target === body) current.set('scroll', body.scrollTop);
      else if (event.target instanceof HTMLElement && event.target.matches('[data-slot="table-container"]')) {
        const index = Array.from(body.querySelectorAll('[data-slot="table-container"]')).indexOf(event.target);
        current.set(`table-${index}`, event.target.scrollTop);
      }
    };
    body.addEventListener('scroll', remember, true);
    return () => body.removeEventListener('scroll', remember, true);
  }, [entries, key, pathname, hash]);
  return null;
}

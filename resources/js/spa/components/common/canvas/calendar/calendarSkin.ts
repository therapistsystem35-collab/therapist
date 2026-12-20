export type CalendarSkin = 'shadcn' | 'classic';

const STORAGE_KEY = 'physio_calendar_skin';

/** Resolve the appointments calendar skin: `?calendar=classic|shadcn` wins, then localStorage, default shadcn. */
export function resolveCalendarSkin(search: string = typeof window !== 'undefined' ? window.location.search : ''): CalendarSkin {
  const fromQuery = new URLSearchParams(search).get('calendar');
  if (fromQuery === 'classic' || fromQuery === 'shadcn') {
    try {
      window.localStorage?.setItem(STORAGE_KEY, fromQuery);
    } catch {
      // ignore quota / private mode
    }
    return fromQuery;
  }

  try {
    const stored = window.localStorage?.getItem(STORAGE_KEY);
    if (stored === 'classic' || stored === 'shadcn') {
      return stored;
    }
  } catch {
    // ignore
  }

  return 'shadcn';
}

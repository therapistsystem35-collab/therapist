import { useEffect, type RefObject } from 'react';
import type { CalendarApi } from '@fullcalendar/react';

type ApiHolder = { getApi: () => CalendarApi } | null;

/**
 * When the frame resizes (toolbar wrap, shell chrome), nudge FullCalendar to remeasure.
 * FC7 dropped public `updateSize()`; re-applying height triggers layout.
 */
export function useCalendarFrameSize(frameRef: RefObject<HTMLElement | null>, calendarRef: RefObject<ApiHolder>): void {
  useEffect(() => {
    const el = frameRef.current;
    if (el === null || typeof ResizeObserver === 'undefined') {
      return;
    }

    let last = 0;
    const observer = new ResizeObserver(() => {
      const now = Date.now();
      if (now - last < 50) {
        return;
      }
      last = now;
      const api = calendarRef.current?.getApi();
      if (api === undefined) {
        return;
      }
      const height = api.getOption('height');
      api.setOption('height', height);
    });

    observer.observe(el);
    return () => observer.disconnect();
  }, [frameRef, calendarRef]);
}

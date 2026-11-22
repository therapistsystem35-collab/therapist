import { forwardRef, useMemo } from 'react';
import type { CalendarOptions } from '@fullcalendar/react';
import { CalendarClassic, type AppointmentsCalendarRef } from './CalendarClassic';
import { CalendarShadcn } from './CalendarShadcn';
import { resolveCalendarSkin } from './calendarSkin';

export type { AppointmentsCalendarRef };

/**
 * Physio appointments grid: FullCalendar 7.
 * Default skin is shadcn/monarch; pass `?calendar=classic` (persisted in localStorage) to flip back.
 */
export const AppointmentsCalendar = forwardRef<AppointmentsCalendarRef, CalendarOptions & { onlineLabel?: string; fill?: boolean }>(
  function AppointmentsCalendar(props, ref) {
    const skin = useMemo(() => resolveCalendarSkin(), []);
    if (skin === 'classic') {
      return <CalendarClassic ref={ref} {...props} />;
    }
    return <CalendarShadcn ref={ref} {...props} />;
  },
);

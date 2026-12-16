import { forwardRef } from 'react';
import type { CalendarOptions } from '@fullcalendar/react';
import { CalendarClassic, type AppointmentsCalendarRef } from './CalendarClassic';

export type { AppointmentsCalendarRef };

/**
 * Physio appointments grid: FullCalendar 7.
 * Use the established HUS calendar skin. The Shadcn/Monarch variant introduced in 1aafc15ec changed
 * event bars, popup styling, and status colors.
 */
export const AppointmentsCalendar = forwardRef<AppointmentsCalendarRef, CalendarOptions & { onlineLabel?: string; fill?: boolean }>(
  function AppointmentsCalendar(props, ref) {
    return <CalendarClassic ref={ref} {...props} />;
  },
);

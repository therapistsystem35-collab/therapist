import { forwardRef, useCallback, useEffect, useRef, type CSSProperties } from 'react';
import FullCalendar, { type CalendarOptions, type DatesSetInfo } from '@fullcalendar/react';
import monarchThemePlugin from '@fullcalendar/react/themes/monarch';
import '@fullcalendar/react/skeleton.css';
import '@fullcalendar/react/themes/monarch/theme.css';
import '@fullcalendar/react/themes/monarch/palettes/purple.css';
import { calendarDefaults, scrollTime } from './calendarDefaults';
import type { AppointmentsCalendarRef } from './CalendarClassic';
import './appointments-calendar.css';
import './fullcalendar.shadcn.css';

/**
 * Shadcn-styled FC7 skin for Physio Appointments (monarch-like soft chips via CSS).
 * Uses FullCalendar directly so Tailwind does not emit the stock EventCalendarViews utility dump into every portal sheet.
 */
export const CalendarShadcn = forwardRef<AppointmentsCalendarRef, CalendarOptions & { onlineLabel?: string; fill?: boolean }>(
  function CalendarShadcn({ onlineLabel, fill = false, ...options }, ref) {
    const defaults = calendarDefaults(onlineLabel, monarchThemePlugin);
    const isTimeGrid = String(options.initialView ?? defaults.initialView).startsWith('timeGrid');
    const calendar = useRef<AppointmentsCalendarRef | null>(null);
    const shownView = useRef<string | null>(null);
    const now = typeof options.now === 'string' ? options.now : undefined;
    const phone = typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;

    const setRef = useCallback(
      (instance: AppointmentsCalendarRef | null) => {
        calendar.current = instance;
        if (typeof ref === 'function') {
          ref(instance);
        } else if (ref !== null) {
          ref.current = instance;
        }
      },
      [ref],
    );

    const clockKnown = now !== undefined;
    useEffect(() => {
      if (clockKnown) {
        calendar.current?.getApi().scrollToTime(scrollTime(now));
      }
      // eslint-disable-next-line react-hooks/exhaustive-deps -- only when the clock first becomes known
    }, [clockKnown]);

    const datesSet = (arg: DatesSetInfo) => {
      if (shownView.current !== null && shownView.current !== arg.view.type && arg.view.type.startsWith('timeGrid')) {
        arg.view.calendar.scrollToTime(scrollTime(now));
      }
      shownView.current = arg.view.type;
      options.datesSet?.(arg);
    };

    return (
      <div
        className={`appointments-page appointments-page--shadcn${fill ? ' h-full' : ''}`}
        style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSSProperties)}
      >
        <div className={`appt-fc-root${fill ? ' h-full' : ''}`}>
          <FullCalendar
            ref={setRef}
            {...defaults}
            popoverClass={`${defaults.popoverClass} appointments-page--shadcn`}
            height={fill || !phone ? '100%' : 'auto'}
            expandRows={!isTimeGrid}
            {...options}
            datesSet={datesSet}
          />
        </div>
      </div>
    );
  },
);

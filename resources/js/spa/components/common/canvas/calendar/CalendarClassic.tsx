import { forwardRef, useCallback, useEffect, useRef, type CSSProperties } from 'react';
import FullCalendar, { type CalendarApi, type CalendarOptions, type DatesSetInfo } from '@fullcalendar/react';
import classicThemePlugin from '@fullcalendar/react/themes/classic';
import '@fullcalendar/react/skeleton.css';
import '@fullcalendar/react/themes/classic/theme.css';
import '@fullcalendar/react/themes/classic/palette.css';
import { calendarDefaults, scrollTime } from './calendarDefaults';
import './fullcalendar.classic.css';
import './appointments-calendar.css';

export type AppointmentsCalendarRef = { getApi: () => CalendarApi };

/**
 * Classic FC7 skin — adapted former FullCalendar 6 wrapper + status CSS.
 * Kept as a reversible fallback (`?calendar=classic`). Prefer CalendarShadcn by default.
 */
export const CalendarClassic = forwardRef<AppointmentsCalendarRef, CalendarOptions & { onlineLabel?: string; fill?: boolean }>(
  function CalendarClassic({ onlineLabel, fill = false, ...options }, ref) {
    const defaults = calendarDefaults(onlineLabel, classicThemePlugin);
    const isTimeGrid = String(options.initialView ?? defaults.initialView).startsWith('timeGrid');
    const calendar = useRef<AppointmentsCalendarRef | null>(null);
    const shownView = useRef<string | null>(null);
    const now = typeof options.now === 'string' ? options.now : undefined;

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
        className={`appointments-page${fill ? ' h-full' : ''}`}
        style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSSProperties)}
      >
        <div className={`appt-fc-root${fill ? ' h-full' : ''}`}>
          <FullCalendar
            ref={setRef}
            {...defaults}
            height={fill || !phoneHeight() ? '100%' : 'auto'}
            expandRows={!isTimeGrid}
            {...options}
            datesSet={datesSet}
          />
        </div>
      </div>
    );
  },
);

function phoneHeight(): boolean {
  return typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;
}

/** @deprecated Use CalendarClassic / AppointmentsCalendar. Kept for imports that still say Calendar. */
export const Calendar = CalendarClassic;

import { useWriteLock } from '@/components/common/readOnly';
import { PlusIcon, Icon } from '@/components/common/icons';
import { Button as UiButton } from '@/components/ui/button';
import { t, tChoice } from '@/lib/i18n/t';
import { AgendaDayList } from './AgendaRow';
import { type AgendaItem, agendaLocale, dayHeading, itemsOn } from './agendaModel';

/** One day of the phone month: its number and how many appointments it holds. Selecting it lists them below; it never opens booking. */
function MonthCountCell({ day, count, selected, today, onSelect }: { day: string; count: number; selected: boolean; today: boolean; onSelect: (day: string) => void }) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      aria-label={`${dayHeading(day)}, ${tChoice('physio.appointments_page.appointment_count', count)}`}
      onClick={() => onSelect(day)}
      className={`flex min-h-[60px] min-w-0 flex-col items-center justify-center gap-0.5 rounded-md bg-primary-soft p-1 ${selected ? 'ring-1 ring-inset ring-primary' : ''}`}
    >
      <span className={`text-base leading-none ${today ? 'font-bold text-primary' : 'font-medium text-foreground'}`}>{Number(day.slice(8))}</span>
      {count > 0 ? (
        <>
          <span className="text-xs font-semibold leading-none text-foreground">{count}</span>
          <span className="text-[10px] leading-none text-muted-foreground">{t('physio.appointments_page.appointments_short')}</span>
        </>
      ) : null}
    </button>
  );
}

/**
 * The month on a phone: a 7-column grid of count buttons (no event chips), then the selected day's appointments with an Add action.
 * `days` are the visible month's days; the grid pads the first week to its weekday.
 */
export function MonthAgenda({ days, items, selectedDay, today, onSelect, onOpen, onAdd, onlineLabel }: {
  days: string[];
  items: AgendaItem[];
  selectedDay: string;
  today: string;
  onSelect: (day: string) => void;
  onOpen: (item: AgendaItem) => void;
  onAdd: () => void;
  onlineLabel: string;
}) {
  const addLock = useWriteLock(true);
  const leading = new Date(`${days[0]}T00:00:00Z`).getUTCDay();
  const weekdays = Array.from({ length: 7 }, (_, index) => new Intl.DateTimeFormat(agendaLocale(), { timeZone: 'UTC', weekday: 'short' }).format(new Date(Date.UTC(2026, 0, 4 + index))));
  const rows = itemsOn(items, selectedDay);

  return (
    <div className="appointments-page flex flex-col gap-4 p-3">
      <fieldset aria-label={t('physio.appointments_page.choose_a_day')} className="m-0 grid min-w-0 grid-cols-7 gap-1 border-0 p-0">
        {weekdays.map((name) => (
          <span key={name} className="pb-1 text-center text-[11px] font-medium text-muted-foreground">{name}</span>
        ))}
        {Array.from({ length: leading }, (_, index) => <span key={`blank-${index}`} aria-hidden="true" />)}
        {days.map((day) => (
          <MonthCountCell key={day} day={day} count={itemsOn(items, day).length} selected={day === selectedDay} today={day === today} onSelect={onSelect} />
        ))}
      </fieldset>

      <section id="appt-month-agenda" aria-label={t('physio.appointments_page.selected_day_appointments')} className="flex flex-col gap-3 rounded-xl border border-border p-4">
        <div className="flex items-center justify-between gap-2">
          <h3 className="min-w-0 text-sm font-semibold text-foreground">
            {dayHeading(selectedDay)}
            <span className="ms-2 text-xs font-normal text-muted-foreground">{tChoice('physio.appointments_page.appointment_count', rows.length)}</span>
          </h3>
          <UiButton type="button" variant="outline" className="h-11 shrink-0 rounded-lg px-3 text-[13px] font-medium" onClick={onAdd} {...addLock}>
            <Icon icon={PlusIcon} />
            {t('physio.appointments_page.add_appointment')}
          </UiButton>
        </div>
        {rows.length === 0
          ? <p className="text-[13px] text-muted-foreground">{t('physio.appointments_page.no_appointments')}</p>
          : <AgendaDayList items={rows} onOpen={onOpen} onlineLabel={onlineLabel} />}
      </section>
    </div>
  );
}

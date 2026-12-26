import { SegmentedControl } from '@/components/common/SegmentedControl';
import { t } from '@/lib/i18n/t';
import { AgendaDayList } from './AgendaRow';
import { type AgendaItem, dayHeading, itemsOn } from './agendaModel';

export type WeekLayout = 'agenda' | 'grid';

/** Below lg the week opens as an agenda; this strip switches to the time grid and back, with a hint while the agenda is on. */
export function WeekLayoutSwitch({ layout, onChange }: { layout: WeekLayout; onChange: (layout: WeekLayout) => void }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-border px-4 py-3">
      <SegmentedControl
        variant="track"
        label={t('physio.appointments_page.week_layout')}
        value={layout}
        onChange={(next) => onChange(next as WeekLayout)}
        options={[
          { value: 'agenda', label: t('physio.appointments_page.agenda') },
          { value: 'grid', label: t('physio.appointments_page.week_grid') },
        ]}
      />
      {layout === 'agenda' ? <p className="min-w-0 text-xs text-muted-foreground">{t('physio.appointments_page.agenda_hint')}</p> : null}
    </div>
  );
}

/** The visible week as one section per day: heading with the count, then that day's appointments, or a short empty line. */
export function WeekAgenda({ days, items, today, onOpen, onlineLabel }: { days: string[]; items: AgendaItem[]; today: string; onOpen: (item: AgendaItem) => void; onlineLabel: string }) {
  return (
    <div className="appointments-page flex flex-col gap-5 p-4">
      {days.map((day) => {
        const rows = itemsOn(items, day);
        const headingId = `week-agenda-${day}`;

        return (
          <section key={day} aria-labelledby={headingId} className="flex flex-col gap-2">
            <h3 id={headingId} className={`flex items-baseline justify-between gap-2 text-sm font-semibold ${day === today ? 'text-primary' : 'text-foreground'}`}>
              <span>{dayHeading(day)}</span>
              <span className="text-xs font-normal text-muted-foreground">{rows.length}</span>
            </h3>
            {rows.length === 0
              ? <p className="text-[13px] text-muted-foreground">{t('physio.appointments_page.no_appointments')}</p>
              : <AgendaDayList items={rows} onOpen={onOpen} onlineLabel={onlineLabel} />}
          </section>
        );
      })}
    </div>
  );
}

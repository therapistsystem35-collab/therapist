import { Fragment } from 'react';
import { t } from '@/lib/i18n/t';

type Stats = { today: number; remaining_week: number; missed_week: number } | null;

/**
 * The page title and the at-a-glance counts. Desktop: one pill beside the title, short labels, "this week" in the tooltip and the
 * accessible name. Phone: a three-column grid under the title, label above value, full labels.
 */
export function AppointmentsHeader({ stats }: { stats: Stats }) {
  const thisWeek = t('physio.appointments_page.this_week').trim();
  const items = [
    { key: 'today', short: t('physio.appointments_page.today'), full: t('physio.appointments_page.today'), value: stats?.today },
    { key: 'remaining', short: t('physio.appointments_page.remaining'), full: `${t('physio.appointments_page.remaining')} ${thisWeek}`, value: stats?.remaining_week },
    { key: 'missed', short: t('physio.appointments_page.missed'), full: `${t('physio.appointments_page.missed')} ${thisWeek}`, value: stats?.missed_week },
  ];

  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-2.5">
      <h1 className="text-[28px] font-bold leading-tight tracking-[-0.03em] text-foreground">{t('physio.appointments_page.appointments')}</h1>
      <div
        role="group"
        aria-label={t('physio.appointments_page.appointment_summary')}
        className="grid w-full grid-cols-3 gap-2 rounded-xl border border-border bg-card px-4 py-2.5 md:flex md:w-auto md:items-baseline md:gap-x-3.5 md:gap-y-1.5 md:rounded-lg"
      >
        {items.map((item, index) => (
          <Fragment key={item.key}>
            {index > 0 ? <span aria-hidden="true" className="hidden text-border md:inline md:leading-none">·</span> : null}
            <div title={item.full} className="flex min-w-0 flex-col md:flex-row md:items-baseline md:gap-1.5">
              <span className="sr-only">{item.full}:</span>
              <span aria-hidden="true" className="text-xs font-medium text-muted-foreground md:hidden">{item.full}</span>
              <span aria-hidden="true" className="hidden text-xs font-medium text-muted-foreground md:inline md:leading-none">{item.short}</span>
              <span className="text-base font-bold text-primary md:leading-none">{item.value ?? '–'}</span>
            </div>
          </Fragment>
        ))}
      </div>
    </div>
  );
}

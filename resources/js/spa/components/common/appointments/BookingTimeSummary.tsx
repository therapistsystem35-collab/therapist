import { Badge } from '@/components/common/Badge';
import { CalendarDaysIcon, ClockIcon, Icon, MapPinIcon } from '@/components/common/icons';
import type { BookingRequestRow } from '@/lib/api/physio/appointments';
import { useT } from '@/lib/i18n/I18nProvider';

export function BookingTimeSummary({ row }: { row: BookingRequestRow }) {
  const { t } = useT();

  return (
    <div className="grid gap-2 rounded-xl border border-primary/15 bg-primary/5 p-3 text-sm [overflow-wrap:anywhere] sm:p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <strong className="text-base font-semibold" dir="auto">{row.name}</strong>
        <Badge tone="primary">{row.typeLabel}</Badge>
      </div>
      <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-primary-ink">
        <Icon icon={CalendarDaysIcon} />
        <span>{t('physio.appointments_page.proposal_requested')}</span>
        <strong className="font-semibold">{row.dateLabel} · {row.timeLabel}</strong>
      </div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-label text-muted-foreground">
        <span className="inline-flex items-center gap-1.5"><Icon icon={ClockIcon} />{row.durationLabel}</span>
        {row.locationName && <span className="inline-flex min-w-0 items-center gap-1.5"><Icon icon={MapPinIcon} /><bdi>{row.locationName}</bdi></span>}
      </div>
      {row.proposal && (
        <div className="border-t border-primary/15 pt-2 font-medium">
          {t('physio.appointments_page.proposal_offered', { time: row.proposal.timeLabel })}
        </div>
      )}
    </div>
  );
}

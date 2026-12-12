import { useBriefUsage } from '../../lib/api/shared/shell';
import { Meter } from '@/components/common/Meter';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n/t';

/*
 * Case briefs meter in the rail footer. Colored: a white card on the brand rail. White and dark: plain text on the rail
 * (the --brief-meter-* colors per theme are in styles/panel-theme.css). The Meter takes no className, so its track ([role=progressbar]) and fill are styled from this wrapper.
 */
const METER =
  'mb-2 p-(--shell-meter-pad) colored:rounded-shell-meter colored:bg-brief-meter-card [&_[role=progressbar]]:h-(--shell-meter-bar-h) [&_[role=progressbar]]:bg-brief-meter-track [&_[data-slot=progress-indicator]]:bg-primary colored:[&_[data-slot=progress-indicator]]:bg-brief-meter-fill';
const METER_TEXT = 'text-(length:--shell-meter-font) leading-[1.2]';

/** Case-brief usage for the signed-in therapist. */
export function BriefUsageMeter() {
  const { data } = useBriefUsage();

  if (!data?.enabled) {
    return null;
  }

  return (
    <div data-brief-usage="" className={METER}>
      <div className="flex items-center justify-between gap-2">
        <span data-brief-usage-label="" className={cn(METER_TEXT, 'text-brief-meter-label')}>{t('physio.shell_brief_usage_meter.case_briefs')}</span>
        <span data-brief-usage-count="" className={cn(METER_TEXT, 'font-semibold tabular-nums text-brief-meter-count')}>
          {data.used} / {data.limit}
        </span>
      </div>
      <div className="mt-1.5">
        <Meter
          value={data.percent}
          label={t('physio.shell_brief_usage_meter.case_brief_usage')}
          valueText={t('physio.shell_brief_usage_meter.used_of_limit', { used: data.used, limit: data.limit })}
        />
      </div>
    </div>
  );
}

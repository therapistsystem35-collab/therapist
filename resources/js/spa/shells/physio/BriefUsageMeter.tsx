import { useBriefUsage } from '../../lib/api/shared/shell';
import { Meter } from '@/components/common/Meter';
import { t } from '@/lib/i18n/t';

/** Case-brief usage for the signed-in therapist. */
export function BriefUsageMeter() {
  const { data } = useBriefUsage();

  if (!data?.enabled) {
    return null;
  }

  return (
    <div data-brief-usage="">
      <div className="flex items-center justify-between gap-2">
        <span data-brief-usage-label="">{t('physio.shell_brief_usage_meter.case_briefs')}</span>
        <span data-brief-usage-count="">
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

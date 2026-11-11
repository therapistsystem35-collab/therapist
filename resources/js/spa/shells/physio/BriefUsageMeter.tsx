import { useBriefUsage } from '../../lib/api/shared/shell';
import { Meter } from '@/components/common/Meter';
import { t } from '@/lib/i18n/t';
import type { ReactNode } from 'react';

/** Sidebar usage meters: patients, storage, and case briefs when enabled. */
export function BriefUsageMeter() {
  const { data } = useBriefUsage();

  if (!data) {
    return null;
  }

  return (
    <div className="flex flex-col gap-3 px-2 pb-2">
      <UsageLine
        label={t('physio.shell_brief_usage_meter.patients')}
        count={data.patients.summary_label}
        meterLabel={t('physio.shell_brief_usage_meter.patient_usage')}
        percent={data.patients.percent}
        valueText={data.patients.summary_label}
      />
      <UsageLine
        label={t('physio.shell_brief_usage_meter.storage')}
        count={data.storage.summary_label}
        meterLabel={t('physio.shell_brief_usage_meter.storage_usage')}
        percent={data.storage.percent}
        valueText={data.storage.summary_label}
      />
      {data.briefs.enabled ? (
        <UsageLine
          label={t('physio.shell_brief_usage_meter.case_briefs')}
          count={`${data.briefs.used} / ${data.briefs.limit}`}
          meterLabel={t('physio.shell_brief_usage_meter.case_brief_usage')}
          percent={data.briefs.percent}
          valueText={t('physio.shell_brief_usage_meter.used_of_limit', { used: data.briefs.used, limit: data.briefs.limit })}
        />
      ) : null}
    </div>
  );
}

function UsageLine({
  label,
  count,
  meterLabel,
  percent,
  valueText,
}: {
  label: string;
  count: string;
  meterLabel: string;
  percent: number | null;
  valueText: string;
}): ReactNode {
  return (
    <div>
      <div className="flex items-center justify-between gap-2 text-label text-muted-foreground">
        <span>{label}</span>
        <span>{count}</span>
      </div>
      {percent !== null ? (
        <div className="mt-1">
          <Meter value={percent} label={meterLabel} valueText={valueText} />
        </div>
      ) : null}
    </div>
  );
}

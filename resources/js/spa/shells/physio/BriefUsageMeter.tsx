import { useQuery } from '@tanstack/react-query';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { Meter } from '@/components/common/Meter';
import { t } from '@/lib/i18n/t';

/**
 * Case-brief usage for the signed-in therapist. Pages that create a brief invalidate
 * queryKeys.physio.briefUsage.
 */
type Usage = { enabled: boolean; used: number; limit: number; percent: number };

export function BriefUsageMeter() {
  const { data } = useQuery({
    queryKey: queryKeys.physio.briefUsage,
    queryFn: async (): Promise<Usage> => (await api.get<{ data: Usage }>('/physio/brief-usage')).data.data,
    staleTime: 60_000,
  });

  if (!data?.enabled) {
    return null;
  }

  return (
    <div className="px-2 pb-2">
      <div className="flex items-center justify-between gap-2 text-label text-muted-foreground">
        <span>{t('physio.shell_brief_usage_meter.case_briefs')}</span>
        <span>
          {data.used} / {data.limit}
        </span>
      </div>
      <div className="mt-1">
        <Meter value={data.percent} label={t('physio.shell_brief_usage_meter.case_brief_usage')} valueText={`${data.used} of ${data.limit}`} />
      </div>
    </div>
  );
}

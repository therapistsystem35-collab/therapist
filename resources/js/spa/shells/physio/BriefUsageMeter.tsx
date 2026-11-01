import { useQuery } from '@tanstack/react-query';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';

/**
 * App\Filament\Physio\Livewire\CaseAgentBriefUsageMeter. Pages that create a brief invalidate
 * queryKeys.physio.briefUsage (today: the `case-agent-brief-usage-changed` Livewire event).
 */
type Usage = { enabled: boolean; used: number; limit: number; percent: number };

export function BriefUsageMeter() {
  const { data } = useQuery({
    queryKey: queryKeys.physio.briefUsage,
    queryFn: async (): Promise<Usage> => (await api.get<{ data: Usage }>('/physio/brief-usage')).data.data,
    staleTime: 60_000,
  });

  return (
    <div>
      {data?.enabled && (
        <div className="physio-brief-usage group-data-[collapsible=icon]:hidden">
          <div className="physio-brief-usage__row">
            <span className="physio-brief-usage__label">Case briefs</span>
            <span className="physio-brief-usage__count">
              {data.used} / {data.limit}
            </span>
          </div>
          <div className="physio-brief-usage__track" role="progressbar" aria-label="Case brief usage" aria-valuemin={0} aria-valuemax={data.limit} aria-valuenow={data.used}>
            <div className="physio-brief-usage__fill" style={{ width: `${data.percent}%` }} />
          </div>
        </div>
      )}
    </div>
  );
}

import { useQuery } from '@tanstack/react-query';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';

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
        <span>Case briefs</span>
        <span>
          {data.used} / {data.limit}
        </span>
      </div>
      <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-[color-mix(in_srgb,var(--muted-foreground)_24%,transparent)]" role="progressbar" aria-label="Case brief usage" aria-valuemin={0} aria-valuemax={data.limit} aria-valuenow={data.used}>
        <div className="h-full bg-primary" style={{ width: `${data.percent}%` }} />
      </div>
    </div>
  );
}

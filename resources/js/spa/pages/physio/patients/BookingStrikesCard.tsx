import { ErrorState } from '@/components/common/ErrorState';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { Text } from '@/components/common/Text';
import { t, tChoice } from '@/lib/i18n/t';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';

/** Online booking no-shows for one patient (spec 14.4). A number at the limit cannot book until it is reset. */
export function BookingStrikesCard({ patientId }: { patientId: string }) {
  const client = useQueryClient();
  const path = `/physio/patients/${encodeURIComponent(patientId)}/booking-strikes`;
  const strikes = useQuery({
    queryKey: queryKeys.physio.bookingStrikes(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: { available: boolean; strikes: number } }>(path)).data.data,
  });
  const reset = useMutation({
    mutationFn: async () => (await api.post<{ message: string }>(`${path}/reset`)).data,
    onSuccess: async (result) => {
      toast({ title: result.message, status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.bookingStrikes(patientId) });
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  if (strikes.isError && strikes.data === undefined) return <ErrorState size="compact" onRetry={() => void strikes.refetch()} retrying={strikes.isFetching} />;
  if (!strikes.data?.available) return null;
  const count = strikes.data.strikes;

  return (
    <Card
      title={t('physio.booking_strikes.title')}
      actions={count > 0 ? (
        <Button variant="secondary" type="button" disabled={reset.isPending} busy={reset.isPending} busyLabel={t('physio.booking_strikes.resetting')} onClick={() => reset.mutate()}>{t('physio.booking_strikes.reset')}</Button>
      ) : undefined}
    >
      <Text>{count > 0 ? tChoice('physio.booking_strikes.some', count, { count }) : t('physio.booking_strikes.none')}</Text>
    </Card>
  );
}

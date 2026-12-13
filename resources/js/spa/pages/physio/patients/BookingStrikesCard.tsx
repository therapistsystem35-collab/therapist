import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/common/Button';
import { SectionCard } from '@/components/common/SectionCard';
import { Text } from '@/components/common/Text';
import { t, tChoice } from '@/lib/i18n/t';
import { useBookingStrikes, useResetPatientStrikes } from '@/lib/api/physio/patientProfile';

/** Online booking no-shows for one patient (spec 14.4). A number at the limit cannot book until it is reset. */
export function BookingStrikesCard({ patientId }: { patientId: string }) {
  const strikes = useBookingStrikes(patientId);
  const reset = useResetPatientStrikes(patientId);

  if (strikes.isError && strikes.data === undefined) return <ErrorState size="compact" onRetry={() => void strikes.refetch()} retrying={strikes.isFetching} />;
  if (!strikes.data?.available) return null;
  const count = strikes.data.strikes;

  return (
    <SectionCard
      eyebrow={t('physio.booking_strikes.title')}
      badge={count > 0 ? (
        <Button writes variant="secondary" type="button" disabled={reset.isPending} busy={reset.isPending} busyLabel={t('physio.booking_strikes.resetting')} onClick={() => reset.mutate()}>{t('physio.booking_strikes.reset')}</Button>
      ) : undefined}
    >
      <Text>{count > 0 ? tChoice('physio.booking_strikes.some', count, { count }) : t('physio.booking_strikes.none')}</Text>
    </SectionCard>
  );
}

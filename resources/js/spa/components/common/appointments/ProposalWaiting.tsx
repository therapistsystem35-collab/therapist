import { Alert } from '@/components/common/Alert';
import { ClockIcon } from '@/components/common/icons';
import { Text } from '@/components/common/Text';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingRequestRow } from '@/lib/api/physio/appointments';

/** A request whose proposed time the patient has not answered: what was offered and until when. */
export function ProposalWaiting({ proposal }: { proposal: NonNullable<BookingRequestRow['proposal']> }) {
  const { t } = useT();

  return (
    <div data-proposal-waiting>
      <Alert tone="neutral" icon={ClockIcon} title={t('physio.appointments_page.proposal_waiting')}>
        <Text weight="semibold">{t('physio.appointments_page.proposal_offered', { time: proposal.timeLabel })}</Text>
        <Text size="caption">{t('physio.appointments_page.proposal_expires', { time: proposal.expiresLabel })}</Text>
        {proposal.sent ? null : <Text size="caption">{t('physio.appointments_page.proposal_not_sent')}</Text>}
        <Text size="caption" tone="muted">{t('physio.appointments_page.proposal_asked')}</Text>
      </Alert>
    </div>
  );
}

import { useEffect, useState } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { ClockIcon } from '@/components/common/icons';
import { Text } from '@/components/common/Text';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingRequestRow } from '@/lib/api/physio/appointments';

type Proposal = NonNullable<BookingRequestRow['proposal']>;

/** Seconds left until `iso`, ticking once a second; only this small component re-renders. */
function useSecondsLeft(iso: string | null): number {
  const left = () => (iso === null ? 0 : Math.max(0, Math.ceil((new Date(iso).getTime() - Date.now()) / 1000)));
  const [seconds, setSeconds] = useState(left);

  useEffect(() => {
    setSeconds(left());
    if (iso === null) return undefined;
    const timer = setInterval(() => setSeconds(left()), 1000);
    return () => clearInterval(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [iso]);

  return seconds;
}

const clock = (seconds: number): string => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

function Countdown({ dispatchAt }: { dispatchAt: string }) {
  const { t } = useT();
  const seconds = useSecondsLeft(dispatchAt);

  return <div data-proposal-countdown><Text size="caption">{t('physio.appointments_page.proposal_countdown', { time: clock(seconds) })}</Text></div>;
}

/** A request whose proposed time the patient has not answered: what was offered, when the message goes or until when it holds. */
export function ProposalWaiting({ proposal, busy, onCancel, onSendNow }: {
  proposal: Proposal;
  busy: boolean;
  onCancel: () => void;
  onSendNow: () => void;
}) {
  const { t } = useT();
  const draft = !proposal.sent && proposal.dispatchAt !== null;
  const hours = proposal.expiresAt === null ? null : Math.max(1, Math.ceil((new Date(proposal.expiresAt).getTime() - Date.now()) / 3_600_000));

  return (
    <div data-proposal-waiting>
      <Alert tone="neutral" icon={ClockIcon} title={t('physio.appointments_page.proposal_waiting')}>
        <Text weight="semibold">{t('physio.appointments_page.proposal_offered', { time: proposal.timeLabel })}</Text>
        {draft && proposal.dispatchAt !== null ? <Countdown dispatchAt={proposal.dispatchAt} /> : null}
        {proposal.sent && hours !== null ? <div data-proposal-sent><Text size="caption">{t('physio.appointments_page.proposal_sent_expires', { hours })}</Text></div> : null}
        <Text size="caption" tone="muted">{t('physio.appointments_page.proposal_asked')}</Text>
        {draft ? (
          <div className="mt-2 flex flex-wrap gap-2">
            {proposal.canCancel ? <Button writes touch variant="secondary" size="sm" disabled={busy} onClick={onCancel}>{t('physio.appointments_page.cancel_proposal')}</Button> : null}
            {proposal.canSendNow ? <Button writes touch size="sm" disabled={busy} onClick={onSendNow}>{t('physio.appointments_page.send_now')}</Button> : null}
          </div>
        ) : null}
      </Alert>
    </div>
  );
}

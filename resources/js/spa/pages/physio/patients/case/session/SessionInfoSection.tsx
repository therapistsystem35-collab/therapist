import { EyeIcon } from '@/components/common/icons';
import { IconCircleButton } from '@/components/common/IconCircleButton';
import { PaymentPill } from '@/components/common/Pill';
import { SessionFact, SessionFactValue, SessionFacts } from '@/components/common/session/SessionFacts';
import { SessionSection } from '@/components/common/session/SessionSection';
import type { SessionPanelData } from '@/lib/api/physio/caseSession';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { panelChoice, panelText } from './sessionFormat';
import type { TextPreview } from './TextPreviewModal';

/** SESSION INFO: the date, duration and payment, and the feedback and notes with a read-only preview. */
export function SessionInfoSection({ session, onPreview }: { session: SessionPanelData; onPreview: (preview: TextPreview) => void }) {
  const { locale } = useLocale();
  const paid = session.payment.count > 0;
  const feedback = session.feedback !== null && session.feedback.trim() !== '' ? session.feedback : null;
  const notes = session.notes !== null && session.notes.trim() !== '' ? session.notes : null;
  const noFeedback = panelText('no_feedback');
  const noNotes = panelText('no_notes');

  return (
    <SessionSection
      tone="info"
      title={panelText('session_info')}
      subtitle={panelText('info_subtitle')}
      collapsedSubtitle={panelText('tap_to_expand')}
      toggleLabel={panelText('toggle_session_info')}
    >
      <SessionFacts>
        <SessionFact label={panelText('fact_date')}>
          <SessionFactValue>{formatServerDay(session.date_label, locale, session.date)}</SessionFactValue>
        </SessionFact>
        <SessionFact label={panelText('fact_duration')}>
          <SessionFactValue empty={!session.duration}>{session.duration ? panelText('minutes', { count: session.duration }) : '—'}</SessionFactValue>
        </SessionFact>
        <SessionFact label={panelText('fact_payment')}>
          <PaymentPill paid={paid}>
            {paid ? panelChoice('paid_summary', session.payment.count, { total: session.payment.total }) : panelText('not_paid_yet')}
          </PaymentPill>
        </SessionFact>
        <SessionFact
          wide
          label={panelText('fact_feedback')}
          action={<IconCircleButton label={panelText('view_full_feedback')} icon={EyeIcon} onClick={() => onPreview({ title: panelText('fact_feedback'), body: feedback ?? noFeedback, empty: feedback === null })} />}
        >
          <SessionFactValue clamp empty={feedback === null}>{feedback ?? noFeedback}</SessionFactValue>
        </SessionFact>
        <SessionFact
          wide
          label={panelText('fact_notes')}
          action={<IconCircleButton label={panelText('view_full_notes')} icon={EyeIcon} onClick={() => onPreview({ title: panelText('fact_notes'), body: notes ?? noNotes, empty: notes === null })} />}
        >
          <SessionFactValue clamp empty={notes === null}>{notes ?? noNotes}</SessionFactValue>
        </SessionFact>
      </SessionFacts>
    </SessionSection>
  );
}

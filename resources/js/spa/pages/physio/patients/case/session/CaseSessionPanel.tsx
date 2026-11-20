import { useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { CalendarDaysIcon } from '@/components/common/icons';
import { SessionPanelFrame } from '@/components/common/session/SessionSection';
import { useSessionPanel } from '@/lib/api/physio/caseSession';
import { isNotFound } from '@/lib/api/errors';
import { AddPaymentModal } from './AddPaymentModal';
import { DeleteSessionModal } from './DeleteSessionModal';
import { EditSessionModal } from './EditSessionModal';
import { SessionExercisesSection } from './SessionExercisesSection';
import { SessionHeading } from './SessionHeading';
import { SessionNotesSection } from './SessionNotesSection';
import { SessionTemplatesSection } from './SessionTemplatesSection';
import { SessionTreatmentSection } from './SessionTreatmentSection';
import { panelText } from './sessionFormat';
import { useSessionLayout } from './useSessionLayout';

export type CaseSessionPanelProps = {
  /** Encrypted patient id. */
  patientId: string;
  /** Encrypted case id. */
  caseId: string;
  /** Encrypted id of the selected session. */
  sessionId: string;
  /** Hides the heading actions and every edit action. */
  caseClosed: boolean;
  /** The therapist's currency code, for the Add payment amount label. */
  currency?: string;
  /** After a successful delete: the page clears the selection and reloads the case. */
  onDeleted: () => void;
  /** After a save that changes what the session list shows (date, duration, pain). */
  onChanged: () => void;
  /** Called once with the "Session 7" h2 when it mounts after the session loads, so the page can scroll to it and focus it. */
  onHeadingReady?: (heading: HTMLElement) => void;
};

/**
 * The selected session of the physio case page: the heading row (title, quiet facts line, Edit session, Add payment and
 * the More menu with Delete session), then the Notes and feedback, Treatment, Exercises and Session assessments cards.
 * It loads its own data; its unsaved texts register with the case page's guard. The list and the session navigation
 * are the page's.
 */
export function CaseSessionPanel(props: CaseSessionPanelProps) {
  // A new session starts with closed dialogs and no half-written treatment.
  return <SessionPanelBody key={props.sessionId} {...props} />;
}

function SessionPanelBody({ patientId, caseId, sessionId, caseClosed, currency, onDeleted, onChanged, onHeadingReady }: CaseSessionPanelProps) {
  const query = useSessionPanel(patientId, caseId, sessionId);
  const [editOpen, setEditOpen] = useState(false);
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const session = query.data;
  const layout = useSessionLayout();
  const heading = useRef<HTMLHeadingElement>(null);
  const reported = useRef(false);
  const loaded = session !== undefined;

  useEffect(() => {
    if (!loaded || reported.current || heading.current === null) {
      return;
    }
    reported.current = true;
    onHeadingReady?.(heading.current);
  }, [loaded, onHeadingReady]);

  if (session === undefined) {
    return (
      <SessionPanelFrame loading={query.isPending} loadingLabel={panelText('loading_session')}>
        {query.isError ? (
          isNotFound(query.error)
            ? <EmptyState appearance="physio" size="compact" icon={CalendarDaysIcon} title={panelText('not_found_title')} description={panelText('not_found_body')} />
            : <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
        ) : null}
      </SessionPanelFrame>
    );
  }

  const closed = caseClosed || session.closed;
  const openEdit = () => setEditOpen(true);

  return (
    <SessionPanelFrame>
      <SessionHeading
        session={session}
        closed={closed}
        headingRef={heading}
        onEdit={openEdit}
        onAddPayment={() => setPaymentOpen(true)}
        onDelete={() => setDeleteOpen(true)}
      />

      <SessionNotesSection session={session} closed={closed} onEdit={openEdit} />
      {layout.showTreatment ? <SessionTreatmentSection patientId={patientId} caseId={caseId} session={session} closed={closed} /> : null}
      {layout.showExercises ? <SessionExercisesSection patientId={patientId} caseId={caseId} session={session} closed={closed} /> : null}
      {layout.showTemplates ? <SessionTemplatesSection patientId={patientId} caseId={caseId} session={session} closed={closed} /> : null}

      {closed ? null : (
        <>
          <EditSessionModal patientId={patientId} caseId={caseId} session={session} open={editOpen} onClose={() => setEditOpen(false)} onSaved={onChanged} />
          <AddPaymentModal patientId={patientId} caseId={caseId} session={session} currency={currency} open={paymentOpen} onClose={() => setPaymentOpen(false)} />
          <DeleteSessionModal patientId={patientId} caseId={caseId} sessionId={session.id} open={deleteOpen} onClose={() => setDeleteOpen(false)} onDeleted={onDeleted} />
        </>
      )}
    </SessionPanelFrame>
  );
}

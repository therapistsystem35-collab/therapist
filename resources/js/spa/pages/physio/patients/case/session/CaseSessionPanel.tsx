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
 * are the page's. Switching sessions keeps this shell mounted so the sidebar stays put and only the panel soft-refreshes.
 */
export function CaseSessionPanel({ patientId, caseId, sessionId, caseClosed, currency, onDeleted, onChanged, onHeadingReady }: CaseSessionPanelProps) {
  const query = useSessionPanel(patientId, caseId, sessionId);
  const [editOpen, setEditOpen] = useState(false);
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const { data: session, isPending, isError, isFetching, error, refetch } = query;
  const layout = useSessionLayout();
  const heading = useRef<HTMLHeadingElement>(null);
  const reportedFor = useRef<string | null>(null);
  // Encrypted ids differ per response, so "ready" is "not still showing the previous session as a placeholder".
  const ready = session !== undefined && !query.isPlaceholderData;
  const waiting = Boolean(query.isFetching && query.isPlaceholderData);

  // A newly selected session starts with closed dialogs (inline editors remount via session.id keys below).
  const [dialogsFor, setDialogsFor] = useState(sessionId);
  if (sessionId !== dialogsFor) {
    setDialogsFor(sessionId);
    setEditOpen(false);
    setPaymentOpen(false);
    setDeleteOpen(false);
  }

  useEffect(() => {
    if (!ready || heading.current === null || reportedFor.current === sessionId) {
      return;
    }
    reportedFor.current = sessionId;
    onHeadingReady?.(heading.current);
  }, [ready, sessionId, onHeadingReady]);

  if (session === undefined) {
    return (
      <SessionPanelFrame loading={isPending} loadingLabel={panelText('loading_session')}>
        {isError ? (
          isNotFound(error)
            ? <EmptyState appearance="physio" size="compact" icon={CalendarDaysIcon} title={panelText('not_found_title')} description={panelText('not_found_body')} />
            : <ErrorState size="compact" onRetry={() => void refetch()} retrying={isFetching} />
        ) : null}
      </SessionPanelFrame>
    );
  }

  if (!ready && isError && !isFetching) {
    return (
      <SessionPanelFrame>
        {isNotFound(error)
          ? <EmptyState appearance="physio" size="compact" icon={CalendarDaysIcon} title={panelText('not_found_title')} description={panelText('not_found_body')} />
          : <ErrorState size="compact" onRetry={() => void refetch()} retrying={isFetching} />}
      </SessionPanelFrame>
    );
  }

  const closed = caseClosed || session.closed;
  const openEdit = () => setEditOpen(true);
  // Keep the previous session painted (no overlay) while the next one loads — only the panel body swaps when ready.

  return (
    <SessionPanelFrame>
      <SessionHeading
        session={session}
        closed={closed || waiting}
        headingRef={heading}
        onEdit={openEdit}
        onAddPayment={() => setPaymentOpen(true)}
        onDelete={() => setDeleteOpen(true)}
      />

      {/* Keyed by the painted session so drafts reset when the loaded session changes (not mid-placeholder). */}
      <SessionNotesSection key={`notes-${session.id}`} patientId={patientId} caseId={caseId} session={session} closed={closed || waiting} />
      {layout.showTreatment ? <SessionTreatmentSection key={`treatment-${session.id}`} patientId={patientId} caseId={caseId} session={session} closed={closed || waiting} /> : null}
      {layout.showExercises ? <SessionExercisesSection key={`exercises-${session.id}`} patientId={patientId} caseId={caseId} session={session} closed={closed || waiting} /> : null}
      {layout.showTemplates ? <SessionTemplatesSection key={`templates-${session.id}`} patientId={patientId} caseId={caseId} session={session} closed={closed || waiting} /> : null}

      {closed || !ready ? null : (
        <>
          <EditSessionModal patientId={patientId} caseId={caseId} session={session} open={editOpen} onClose={() => setEditOpen(false)} onSaved={onChanged} />
          <AddPaymentModal patientId={patientId} caseId={caseId} session={session} currency={currency} open={paymentOpen} onClose={() => setPaymentOpen(false)} />
          <DeleteSessionModal patientId={patientId} caseId={caseId} sessionId={session.id} open={deleteOpen} onClose={() => setDeleteOpen(false)} onDeleted={onDeleted} />
        </>
      )}
    </SessionPanelFrame>
  );
}

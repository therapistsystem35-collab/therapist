import { useState } from 'react';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { CalendarDaysIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { SessionPanelFrame, SessionToolbar } from '@/components/common/session/SessionSection';
import { SoftButton } from '@/components/common/SoftButton';
import { useSessionPanel } from '@/lib/api/physio/caseSession';
import { isNotFound } from '@/lib/api/errors';
import { AddPaymentModal } from './AddPaymentModal';
import { DeleteSessionModal } from './DeleteSessionModal';
import { EditSessionModal } from './EditSessionModal';
import { SessionExercisesSection } from './SessionExercisesSection';
import { SessionInfoSection } from './SessionInfoSection';
import { SessionTemplatesSection } from './SessionTemplatesSection';
import { SessionTreatmentSection } from './SessionTreatmentSection';
import { panelText } from './sessionFormat';
import { useSessionLayout } from './useSessionLayout';
import { TextPreviewModal, type TextPreview } from './TextPreviewModal';

export type CaseSessionPanelProps = {
  /** Encrypted patient id. */
  patientId: string;
  /** Encrypted case id. */
  caseId: string;
  /** Encrypted id of the selected session. */
  sessionId: string;
  /** Hides the toolbar and every edit action. */
  caseClosed: boolean;
  /** The therapist's currency code, for the Add Payment amount label. */
  currency?: string;
  /** After a successful delete: the page clears the selection and reloads the case. */
  onDeleted: () => void;
  /** After a save that changes what the carousel shows (date, duration, pain). */
  onChanged: () => void;
};

/**
 * The selected session of the physio case page (Filament CaseSessionPanel): the toolbar and the Info, Treatment,
 * Exercises and Assigned templates sections. It loads its own data; its unsaved texts register with the case page's guard.
 */
export function CaseSessionPanel(props: CaseSessionPanelProps) {
  // A new session starts with closed dialogs and no half-written treatment.
  return <SessionPanelBody key={props.sessionId} {...props} />;
}

function SessionPanelBody({ patientId, caseId, sessionId, caseClosed, currency, onDeleted, onChanged }: CaseSessionPanelProps) {
  const query = useSessionPanel(patientId, caseId, sessionId);
  const [editOpen, setEditOpen] = useState(false);
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [preview, setPreview] = useState<TextPreview | null>(null);
  const session = query.data;
  const layout = useSessionLayout();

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

  return (
    <SessionPanelFrame>
      {closed ? null : (
        <SessionToolbar>
          <SoftButton tone="warning" icon={<Icon icon={PlusIcon} />} onClick={() => setPaymentOpen(true)}>{panelText('add_payment')}</SoftButton>
          <SoftButton tone="info" icon={<Icon icon={PencilIcon} />} onClick={() => setEditOpen(true)}>{panelText('edit_session')}</SoftButton>
          <SoftButton tone="danger" icon={<Icon icon={Trash2Icon} />} onClick={() => setDeleteOpen(true)}>{panelText('delete_session')}</SoftButton>
        </SessionToolbar>
      )}

      <SessionInfoSection session={session} onPreview={setPreview} />
      {layout.showTreatment ? <SessionTreatmentSection patientId={patientId} caseId={caseId} session={session} closed={closed} onPreview={setPreview} /> : null}
      {layout.showExercises ? <SessionExercisesSection patientId={patientId} caseId={caseId} session={session} closed={closed} /> : null}
      {layout.showTemplates ? <SessionTemplatesSection patientId={patientId} caseId={caseId} session={session} closed={closed} /> : null}

      {closed ? null : (
        <>
          <EditSessionModal patientId={patientId} caseId={caseId} session={session} open={editOpen} onClose={() => setEditOpen(false)} onSaved={onChanged} />
          <AddPaymentModal patientId={patientId} caseId={caseId} session={session} currency={currency} open={paymentOpen} onClose={() => setPaymentOpen(false)} />
          <DeleteSessionModal patientId={patientId} caseId={caseId} sessionId={session.id} open={deleteOpen} onClose={() => setDeleteOpen(false)} onDeleted={onDeleted} />
        </>
      )}
      <TextPreviewModal preview={preview} onClose={() => setPreview(null)} />
    </SessionPanelFrame>
  );
}

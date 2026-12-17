import { caseAction } from '@/components/common/casepage/CaseControls';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { TemplateEntryTable } from '@/components/common/casepage/TemplateEntryTable';
import { Icon, PlusIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { ModalLead } from '@/components/common/session/SessionModalParts';
import { SessionSection } from '@/components/common/session/SessionSection';
import { useDeleteSessionTemplate, type SessionPanelData, type SessionTemplateRow } from '@/lib/api/physio/caseSession';
import { AssignTemplateModal } from './AssignTemplateModal';
import { panelText } from './sessionFormat';
import { TemplateFillModal, type TemplateTarget } from './TemplateFillModal';

/**
 * SESSION ASSESSMENTS: the templates assigned to this session, in the same table as the case Assessments tab. The
 * session keeps its own rules: while open, an unfilled template can be deleted too; once closed, every row offers View.
 */
export function SessionTemplatesSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const remove = useDeleteSessionTemplate(patientId, caseId, session.id);
  const [assignOpen, setAssignOpen] = useState(false);
  const [target, setTarget] = useState<TemplateTarget | null>(null);
  const [removing, setRemoving] = useState<SessionTemplateRow | null>(null);
  const rows = session.templates;
  const title = panelText('templates_title');

  return (
    <SessionSection
      title={title}
      action={closed ? undefined : <Button writes variant="tinted" size="record" faceClassName={caseAction} icon={<Icon icon={PlusIcon} />} onClick={() => setAssignOpen(true)}>{panelText('assign_template')}</Button>}
    >
      {rows.length === 0 ? (
        <CaseEmptyLine>{panelText('empty_templates')}</CaseEmptyLine>
      ) : (
        <TemplateEntryTable
          label={title}
          rows={rows}
          closed={closed}
          editFilled
          deleteUnfilled
          viewWhenClosedUnfilled
          onFill={(row) => setTarget({ entryId: row.id, mode: 'fill' })}
          onView={(row) => setTarget({ entryId: row.id, mode: 'view' })}
          onDelete={setRemoving}
        />
      )}

      {!closed ? (
        <AssignTemplateModal
          patientId={patientId}
          caseId={caseId}
          sessionId={session.id}
          templates={session.assignable_templates}
          open={assignOpen}
          onClose={() => setAssignOpen(false)}
        />
      ) : null}
      <TemplateFillModal patientId={patientId} caseId={caseId} sessionId={session.id} closed={closed} target={target} onClose={() => setTarget(null)} />
      <ConfirmModal writes
        title={panelText('remove_template_title')}
        subtitle={panelText('remove_template_subtitle')}
        dialogId="remove-entry"
        variant="danger"
        open={removing !== null}
        locked={remove.isPending}
        busy={remove.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => { if (removing !== null) remove.mutate(removing.id, { onSuccess: () => setRemoving(null) }); }}
        confirmLabel={panelText('remove_template')}
        busyLabel={panelText('removing')}
      >
        <ModalLead lead={panelText('remove_template_lead', { name: removing?.name ?? panelText('this_template') })}>{panelText('remove_template_copy')}</ModalLead>
      </ConfirmModal>
    </SessionSection>
  );
}

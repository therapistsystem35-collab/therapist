import { useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { CopyIcon, Icon, PlusIcon } from '@/components/common/icons';
import { EmptyState } from '@/components/common/EmptyState';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { RecordTable, RecordTableActions, RecordTableCell, RecordTableRow, type RecordTableColumn } from '@/components/common/RecordTable';
import { CellName, ExercisesEmpty } from '@/components/common/session/SessionTable';
import { ModalLead } from '@/components/common/session/SessionModalParts';
import { SessionSection } from '@/components/common/session/SessionSection';
import { SoftButton } from '@/components/common/SoftButton';
import { useDeleteSessionTemplate, type SessionPanelData, type SessionTemplateRow } from '@/lib/api/physio/caseSession';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { AssignTemplateModal } from './AssignTemplateModal';
import { panelText } from './sessionFormat';
import { TemplateFillModal, type TemplateTarget } from './TemplateFillModal';

/** ASSIGNED TEMPLATES: the re-assessment forms of this session, with fill, view and remove. */
export function SessionTemplatesSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const { locale } = useLocale();
  const remove = useDeleteSessionTemplate(patientId, caseId, session.id);
  const [assignOpen, setAssignOpen] = useState(false);
  const [target, setTarget] = useState<TemplateTarget | null>(null);
  const [removing, setRemoving] = useState<SessionTemplateRow | null>(null);
  const rows = session.templates;
  const day = (label: string | null) => (label === null ? '—' : formatServerDay(label, locale));
  const columns: RecordTableColumn[] = [
    { key: 'template', header: panelText('col_template') },
    { key: 'status', header: panelText('col_status') },
    { key: 'assigned', header: panelText('col_assigned') },
    { key: 'filled', header: panelText('col_last_filled') },
    { key: 'actions', header: panelText('col_actions') },
  ];

  return (
    <SessionSection
      tone="templates"
      title={panelText('templates_title')}
      subtitle={panelText('templates_subtitle')}
      collapsedSubtitle={panelText('tap_to_expand')}
      toggleLabel={panelText('toggle_templates')}
      padded={false}
      actions={!closed ? <Button variant="primary" size="section" icon={<Icon icon={PlusIcon} />} onClick={() => setAssignOpen(true)}>{panelText('assign_template')}</Button> : undefined}
    >
      {rows.length === 0 ? (
        <ExercisesEmpty>
          <EmptyState appearance="physio" size="compact" icon={CopyIcon} title={panelText('empty_templates')} description={panelText('empty_templates_hint')} />
        </ExercisesEmpty>
      ) : (
        <RecordTable columns={columns} label={panelText('templates_title')}>
          {rows.map((row) => (
            <RecordTableRow key={row.id}>
              <RecordTableCell label={panelText('col_template')}><CellName title={row.name}>{row.name}</CellName></RecordTableCell>
              <RecordTableCell label={panelText('col_status')}>
                <Badge tone={row.filled ? 'success' : 'warning'}>{row.filled ? panelText('status_filled') : panelText('status_not_filled')}</Badge>
              </RecordTableCell>
              <RecordTableCell label={panelText('col_assigned')}>{day(row.assigned_at_label)}</RecordTableCell>
              <RecordTableCell label={panelText('col_last_filled')}>{day(row.filled ? row.filled_at_label : null)}</RecordTableCell>
              <RecordTableCell label={panelText('col_actions')}>
                <RecordTableActions>
                  <SoftButton tone="info" onClick={() => setTarget({ entryId: row.id, mode: row.filled || closed ? 'view' : 'fill' })}>
                    {row.filled || closed ? panelText('view') : panelText('fill')}
                  </SoftButton>
                  {closed ? null : <SoftButton tone="danger" onClick={() => setRemoving(row)}>{panelText('delete')}</SoftButton>}
                </RecordTableActions>
              </RecordTableCell>
            </RecordTableRow>
          ))}
        </RecordTable>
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
      <ConfirmModal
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

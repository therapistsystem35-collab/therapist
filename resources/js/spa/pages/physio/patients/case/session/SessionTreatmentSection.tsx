import { caseAction } from '@/components/common/casepage/CaseControls';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { CaseEditButton, CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { FormFieldError } from '@/components/common/FormFieldError';
import { SessionClampText, TreatmentBody, TreatmentEditor, TreatmentEditorFooter } from '@/components/common/session/SessionText';
import { SessionSection } from '@/components/common/session/SessionSection';
import { useSaveTreatment, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText } from './sessionFormat';

const FIELD_ID = 'session-treatment-draft';

/**
 * TREATMENT: the text cut to six lines with "Show more", or the inline editor. Empty: one line with an "Add" link that
 * opens the editor. The editor's unsaved text is registered with the case page.
 */
export function SessionTreatmentSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const save = useSaveTreatment(patientId, caseId, session.id);
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState('');
  const treatment = session.treatment !== null && session.treatment.trim() !== '' ? session.treatment : null;
  useCaseUnsaved('session-treatment', editing && draft !== (session.treatment ?? ''));

  // Closing the case ends any open edit.
  const [wasClosed, setWasClosed] = useState(closed);
  if (closed !== wasClosed) {
    setWasClosed(closed);
    if (closed) setEditing(false);
  }

  const start = () => {
    save.reset();
    setDraft(session.treatment ?? '');
    setEditing(true);
  };
  const cancel = () => {
    save.reset();
    setEditing(false);
  };
  const submit = () => save.mutate(draft, { onSuccess: () => setEditing(false) });

  const action = closed || editing || treatment === null
    ? undefined
    : <CaseEditButton label={panelText('edit_treatment')} onClick={start}>{panelText('edit')}</CaseEditButton>;

  return (
    <SessionSection title={panelText('treatment')} action={action}>
      {editing ? (
        <TreatmentBody>
          <TreatmentEditor
            id={FIELD_ID}
            aria-label={panelText('treatment')}
            maxLength={5000}
            placeholder={panelText('treatment_placeholder')}
            value={draft}
            disabled={save.isPending}
            invalid={Boolean(save.fieldErrors.sessionTreatmentDraft)}
            onChange={(event) => setDraft(event.target.value)}
          />
          <FormFieldError field={FIELD_ID} error={save.fieldErrors.sessionTreatmentDraft} />
          <TreatmentEditorFooter>
            <Button variant="ghost" size="record" faceClassName={caseAction} disabled={save.isPending} onClick={cancel}>{panelText('cancel')}</Button>
            <Button writes variant="primary" size="record" faceClassName={caseAction} busy={save.isPending} busyLabel={panelText('saving')} onClick={submit}>{panelText('save_treatment')}</Button>
          </TreatmentEditorFooter>
        </TreatmentBody>
      ) : treatment !== null ? (
        <SessionClampText>{treatment}</SessionClampText>
      ) : (
        closed ? (
          <CaseEmptyLine>{panelText('no_treatment_closed')}</CaseEmptyLine>
        ) : (
          <CaseEmptyLine action={panelText('add')} actionLabel={panelText('add_treatment')} onAction={start}>{panelText('no_treatment')}</CaseEmptyLine>
        )
      )}
    </SessionSection>
  );
}

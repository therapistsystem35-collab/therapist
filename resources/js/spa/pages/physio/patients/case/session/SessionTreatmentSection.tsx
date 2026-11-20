import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { CaseEditButton, CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Icon, PencilIcon } from '@/components/common/icons';
import { ClampedText, TreatmentBody, TreatmentEditor, TreatmentEditorFooter } from '@/components/common/session/SessionText';
import { SessionSection } from '@/components/common/session/SessionSection';
import { useSaveTreatment, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText } from './sessionFormat';

const FIELD_ID = 'session-treatment-draft';

/**
 * TREATMENT: the text cut to six lines with "Show more", or the inline editor. Empty: one line and one "Write treatment"
 * button on the title row. The editor's unsaved text is registered with the case page.
 */
export function SessionTreatmentSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const save = useSaveTreatment(patientId, caseId, session.id);
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState('');
  const treatment = session.treatment !== null && session.treatment.trim() !== '' ? session.treatment : null;
  useCaseUnsaved('session-treatment', editing && draft !== (session.treatment ?? ''));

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

  const action = closed || editing
    ? undefined
    : treatment === null
      ? <Button variant="secondary" size="record" icon={<Icon icon={PencilIcon} />} onClick={start}>{panelText('write_treatment')}</Button>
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
            <Button variant="ghost" size="record" disabled={save.isPending} onClick={cancel}>{panelText('cancel')}</Button>
            <Button variant="primary" size="record" busy={save.isPending} busyLabel={panelText('saving')} onClick={submit}>{panelText('save_treatment')}</Button>
          </TreatmentEditorFooter>
        </TreatmentBody>
      ) : treatment !== null ? (
        <ClampedText expandable>{treatment}</ClampedText>
      ) : (
        <CaseEmptyLine>{closed ? panelText('no_treatment_closed') : panelText('no_treatment')}</CaseEmptyLine>
      )}
    </SessionSection>
  );
}

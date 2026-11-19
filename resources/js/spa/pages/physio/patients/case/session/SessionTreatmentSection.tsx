import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { FormFieldError } from '@/components/common/FormFieldError';
import { FileTextIcon, Icon, PencilIcon } from '@/components/common/icons';
import { ClampedText, TreatmentBody, TreatmentEditor, TreatmentEditorFooter, ViewMoreLink } from '@/components/common/session/SessionText';
import { SessionSection } from '@/components/common/session/SessionSection';
import { SoftButton } from '@/components/common/SoftButton';
import { useSaveTreatment, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText } from './sessionFormat';
import type { TextPreview } from './TextPreviewModal';

/** The treatment is cut after this many characters before "View full" appears (Filament: strlen > 140). */
const LONG_TEXT = 140;
const FIELD_ID = 'session-treatment-draft';

/** TREATMENT: the text as read, or the inline editor. The editor's unsaved text is registered with the case page. */
export function SessionTreatmentSection({
  patientId,
  caseId,
  session,
  closed,
  onPreview,
}: {
  patientId: string;
  caseId: string;
  session: SessionPanelData;
  closed: boolean;
  onPreview: (preview: TextPreview) => void;
}) {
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
  const writeLabel = treatment === null ? panelText('write_treatment') : panelText('edit');
  const subtitle = editing ? panelText('treatment_editing') : treatment !== null ? panelText('treatment_recorded') : panelText('treatment_what_was_done');
  const emptyHint = closed ? panelText('no_treatment_closed') : panelText('no_treatment_hint');

  return (
    <SessionSection
      tone="treatment"
      title={panelText('treatment')}
      subtitle={subtitle}
      collapsedSubtitle={editing ? undefined : panelText('tap_to_expand')}
      toggleLabel={panelText('toggle_treatment')}
      actions={!closed && !editing ? <SoftButton tone="info" icon={<Icon icon={PencilIcon} />} onClick={start}>{writeLabel}</SoftButton> : undefined}
    >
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
            <Button variant="secondary" size="section" disabled={save.isPending} onClick={cancel}>{panelText('cancel')}</Button>
            <Button variant="primary" size="section" busy={save.isPending} busyLabel={panelText('saving')} onClick={submit}>{panelText('save_treatment')}</Button>
          </TreatmentEditorFooter>
        </TreatmentBody>
      ) : treatment !== null ? (
        <TreatmentBody>
          <ClampedText>{treatment}</ClampedText>
          {treatment.length > LONG_TEXT ? (
            <ViewMoreLink onClick={() => onPreview({ title: panelText('treatment'), body: treatment, empty: false })}>{panelText('view_full')}</ViewMoreLink>
          ) : null}
        </TreatmentBody>
      ) : (
        <EmptyState
          appearance="physio"
          size="compact"
          icon={FileTextIcon}
          title={panelText('no_treatment')}
          description={emptyHint}
          action={closed ? undefined : <SoftButton tone="info" icon={<Icon icon={PencilIcon} />} onClick={start}>{panelText('write_treatment')}</SoftButton>}
        />
      )}
    </SessionSection>
  );
}

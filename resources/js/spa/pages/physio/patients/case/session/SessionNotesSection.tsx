import { caseAction } from '@/components/common/casepage/CaseControls';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { CaseEditButton, CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { FormFieldError } from '@/components/common/FormFieldError';
import { SessionClampText, TreatmentBody, TreatmentEditor, TreatmentEditorFooter } from '@/components/common/session/SessionText';
import { SessionMutedText, SessionSection, SessionTextBlock, SessionTextColumns } from '@/components/common/session/SessionSection';
import { useSaveNotes, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText } from './sessionFormat';

const NOTES_ID = 'session-notes-draft';
const FEEDBACK_ID = 'session-feedback-draft';

const filled = (text: string | null): string | null => (text !== null && text.trim() !== '' ? text : null);

/**
 * NOTES AND FEEDBACK: the two texts side by side from 1024px when both are written, each cut at eight lines with a fade
 * and "Show more", or the inline editor (same pattern as Treatment). Empty: one line with an "Add" link that opens the
 * editor. The editor's unsaved text is registered with the case page.
 */
export function SessionNotesSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const save = useSaveNotes(patientId, caseId, session.id);
  const [editing, setEditing] = useState(false);
  const [notesDraft, setNotesDraft] = useState('');
  const [feedbackDraft, setFeedbackDraft] = useState('');
  const notes = filled(session.notes);
  const feedback = filled(session.feedback);
  const empty = notes === null && feedback === null;
  const dirty = editing && (notesDraft !== (session.notes ?? '') || feedbackDraft !== (session.feedback ?? ''));
  useCaseUnsaved('session-notes', dirty);

  // Closing the case ends any open edit.
  const [wasClosed, setWasClosed] = useState(closed);
  if (closed !== wasClosed) {
    setWasClosed(closed);
    if (closed) setEditing(false);
  }

  const start = () => {
    save.reset();
    setNotesDraft(session.notes ?? '');
    setFeedbackDraft(session.feedback ?? '');
    setEditing(true);
  };
  const cancel = () => {
    save.reset();
    setEditing(false);
  };
  const submit = () => save.mutate({ notes: notesDraft, feedback: feedbackDraft }, { onSuccess: () => setEditing(false) });

  const action = closed || editing || empty
    ? undefined
    : <CaseEditButton label={panelText('edit_notes_feedback')} onClick={start}>{panelText('edit')}</CaseEditButton>;

  return (
    <SessionSection title={panelText('notes_feedback')} action={action}>
      {editing ? (
        <TreatmentBody>
          <SessionTextColumns>
            <SessionTextBlock label={panelText('fact_notes')}>
              <TreatmentEditor
                id={NOTES_ID}
                aria-label={panelText('fact_notes')}
                maxLength={5000}
                placeholder={panelText('notes_placeholder')}
                value={notesDraft}
                disabled={save.isPending}
                invalid={Boolean(save.fieldErrors.sessionNotesDraft)}
                onChange={(event) => setNotesDraft(event.target.value)}
              />
              <FormFieldError field={NOTES_ID} error={save.fieldErrors.sessionNotesDraft} />
            </SessionTextBlock>
            <SessionTextBlock label={panelText('fact_feedback')}>
              <TreatmentEditor
                id={FEEDBACK_ID}
                aria-label={panelText('fact_feedback')}
                maxLength={5000}
                placeholder={panelText('feedback_placeholder')}
                value={feedbackDraft}
                disabled={save.isPending}
                invalid={Boolean(save.fieldErrors.sessionFeedbackDraft)}
                onChange={(event) => setFeedbackDraft(event.target.value)}
              />
              <FormFieldError field={FEEDBACK_ID} error={save.fieldErrors.sessionFeedbackDraft} />
            </SessionTextBlock>
          </SessionTextColumns>
          <TreatmentEditorFooter>
            <Button variant="ghost" size="record" faceClassName={caseAction} disabled={save.isPending} onClick={cancel}>{panelText('cancel')}</Button>
            <Button writes variant="primary" size="record" faceClassName={caseAction} busy={save.isPending} busyLabel={panelText('saving')} onClick={submit}>{panelText('save_notes_feedback')}</Button>
          </TreatmentEditorFooter>
        </TreatmentBody>
      ) : empty ? (
        closed ? (
          <CaseEmptyLine>{panelText('no_notes_feedback')}</CaseEmptyLine>
        ) : (
          <CaseEmptyLine action={panelText('add')} actionLabel={panelText('add_notes_feedback')} onAction={start}>{panelText('no_notes_feedback')}</CaseEmptyLine>
        )
      ) : (
        <SessionTextColumns single={notes === null || feedback === null}>
          <SessionTextBlock label={panelText('fact_notes')}>
            {notes === null ? <SessionMutedText>{panelText('no_notes')}</SessionMutedText> : <SessionClampText>{notes}</SessionClampText>}
          </SessionTextBlock>
          <SessionTextBlock label={panelText('fact_feedback')}>
            {feedback === null ? <SessionMutedText>{panelText('no_feedback')}</SessionMutedText> : <SessionClampText>{feedback}</SessionClampText>}
          </SessionTextBlock>
        </SessionTextColumns>
      )}
    </SessionSection>
  );
}

import { CaseEditButton, CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { SessionMutedText, SessionSection, SessionTextBlock, SessionTextColumns } from '@/components/common/session/SessionSection';
import { SessionClampText } from '@/components/common/session/SessionText';
import type { SessionPanelData } from '@/lib/api/physio/caseSession';
import { panelText } from './sessionFormat';

const filled = (text: string | null): string | null => (text !== null && text.trim() !== '' ? text : null);

/**
 * NOTES AND FEEDBACK: one card, the two texts side by side from 1024px when both are written (one column when only one is), each cut at eight lines with a fade and "Show more". Both
 * are written in Edit session: when both are empty the card is one line with an "Add" link that opens it.
 */
export function SessionNotesSection({ session, closed, onEdit }: { session: SessionPanelData; closed: boolean; onEdit: () => void }) {
  const notes = filled(session.notes);
  const feedback = filled(session.feedback);
  const empty = notes === null && feedback === null;
  const edit = closed || empty ? undefined : <CaseEditButton label={panelText('edit_notes_feedback')} onClick={onEdit}>{panelText('edit')}</CaseEditButton>;

  return (
    <SessionSection title={panelText('notes_feedback')} action={edit}>
      {empty ? (
        closed ? (
          <CaseEmptyLine>{panelText('no_notes_feedback')}</CaseEmptyLine>
        ) : (
          <CaseEmptyLine action={panelText('add')} actionLabel={panelText('add_notes_feedback')} onAction={onEdit}>{panelText('no_notes_feedback')}</CaseEmptyLine>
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

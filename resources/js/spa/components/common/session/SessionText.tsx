import { forwardRef, type ReactNode, type TextareaHTMLAttributes } from 'react';
import { CaseClamp } from '../casepage/CaseLongText';
import { CASE_READING_TEXT } from '../casepage/caseReading';
import { Textarea } from '../Textarea';

/*
 * The long texts of the session panel and the case page: a text cut at eight lines (15px, line height 1.6, 70 characters wide) with the fade and
 * "Show more" / "Show less", and the inline treatment editor (min height 8.5rem, 14px radius).
 */

const SESSION_TEXT = `m-0 max-w-[70ch] ${CASE_READING_TEXT} [overflow-wrap:anywhere] break-words whitespace-pre-wrap text-foreground`;

/** A session text (notes, feedback, treatment): 15px, 70 characters wide, clamped at eight lines with the fade and "Show more" / "Show less". */
export function SessionClampText({ children }: { children: string }) {
  return (
    <CaseClamp watch={children}>
      <p className={SESSION_TEXT}>{children}</p>
    </CaseClamp>
  );
}

type TreatmentEditorProps = Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'className' | 'style' | 'rows'> & { invalid?: boolean };

/** The inline treatment editor: five rows, at least 8.5rem tall, 14px radius, an accent focus ring. */
export const TreatmentEditor = forwardRef<HTMLTextAreaElement, TreatmentEditorProps>(function TreatmentEditor(props, ref) {
  return (
    <div className="w-full [&_[data-slot=textarea]]:min-h-[8.5rem] [&_[data-slot=textarea]]:rounded-[0.875rem] [&_[data-slot=textarea]]:px-4 [&_[data-slot=textarea]]:py-[0.875rem] [&_[data-slot=textarea]]:text-sm [&_[data-slot=textarea]]:leading-[1.6]">
      <Textarea ref={ref} rows={5} {...props} />
    </div>
  );
});

/** The row under the editor: a hairline, then Cancel and Save at the end. */
export function TreatmentEditorFooter({ children }: { children?: ReactNode }) {
  return <div className="flex flex-wrap justify-end gap-2 border-t border-tile pt-1">{children}</div>;
}

/** The treatment editor's column: the field, its error and the footer, 0.625rem apart. */
export function TreatmentBody({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col gap-2.5">{children}</div>;
}

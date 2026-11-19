import { forwardRef, type ReactNode, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import { Textarea } from '../Textarea';

/*
 * The long texts of the session panel: the treatment (Filament .psd-treatment-content: 14px, line height 1.6, cut to
 * 6 lines), its inline editor (.psd-treatment-editor__input: min height 8.5rem, 14px radius) and the read-only preview body.
 */

/** The treatment as read: the whole text, cut to six lines. */
export function ClampedText({ children }: { children?: string }) {
  return <p className="m-0 line-clamp-6 text-sm leading-[1.6] [overflow-wrap:anywhere] break-words whitespace-pre-wrap text-foreground">{children}</p>;
}

/** The text of the preview modal (.psd-session-text-preview__body): 15px, scrolls past 24rem; `empty` is the muted unset text. */
export function PreviewText({ empty = false, children }: { empty?: boolean; children?: string }) {
  return (
    <p className={cn('m-0 max-h-[min(60vh,24rem)] overflow-y-auto px-[0.875rem] pt-3 pb-4 text-[0.9375rem] leading-[1.6] font-medium [overflow-wrap:anywhere] break-words whitespace-pre-wrap', empty ? 'text-muted-foreground' : 'text-foreground')}>
      {children}
    </p>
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

/** "View full" under a clamped text: an accent underlined text button (.psd-treatment-content__more). */
export function ViewMoreLink({ onClick, children }: { onClick: () => void; children?: ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="self-start border-0 bg-transparent p-0 text-[0.8125rem] font-semibold text-primary underline underline-offset-2 hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-md:min-h-11"
    >
      {children}
    </button>
  );
}

/** The column under the section head of the treatment: the text and its link, 0.625rem apart. */
export function TreatmentBody({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col gap-2.5 pt-1">{children}</div>;
}

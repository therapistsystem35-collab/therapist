import { forwardRef, useRef, useState, type ReactNode, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { useClampOverflow } from '../RecordTable';
import { Textarea } from '../Textarea';

/*
 * The long texts of the session panel and the case page: a text cut to 6 lines (14px, line height 1.6) with an optional
 * "Show more" / "Show less", and the inline treatment editor (min height 8.5rem, 14px radius).
 */

const CLAMPED = 'm-0 text-sm leading-[1.6] [overflow-wrap:anywhere] break-words whitespace-pre-wrap text-foreground';

/** The treatment as read: the whole text, cut to six lines; `expandable` adds "Show more" / "Show less" when it overflows. */
export function ClampedText({ children, expandable = false }: { children?: string; expandable?: boolean }) {
  if (expandable) {
    return <ExpandableClampedText>{children}</ExpandableClampedText>;
  }

  return <p className="m-0 line-clamp-6 text-sm leading-[1.6] [overflow-wrap:anywhere] break-words whitespace-pre-wrap text-foreground">{children}</p>;
}

function ExpandableClampedText({ children }: { children?: string }) {
  const { t } = useT();
  const ref = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
  const overflow = useClampOverflow(ref, open, children);

  return (
    <div className="flex flex-col items-start gap-1">
      <p ref={ref} className={cn(CLAMPED, !open && 'line-clamp-6')}>{children}</p>
      {overflow || open ? (
        <button
          type="button"
          aria-expanded={open}
          onClick={() => setOpen((value) => !value)}
          className="cursor-pointer border-0 bg-transparent p-0 text-[0.8125rem] font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:min-h-11"
        >
          {open ? t('kit.show_less') : t('kit.show_more')}
        </button>
      ) : null}
    </div>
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

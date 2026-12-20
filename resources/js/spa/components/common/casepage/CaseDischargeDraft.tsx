import { useId, useState, type ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { CaseTextButton } from './CaseLongText';
import { CaseNoteText } from './CaseNoteText';
import { firstSentence, type NoteBlockTitles, type NoteLabelSets } from './caseText';

/**
 * A saved discharge summary on an open case, as one line: a neutral "Draft" badge, the first sentence on one line, then
 * View (expands the full text in place) and the page's Edit action. Hide collapses it again.
 */
export function CaseDischargeDraft({
  text,
  draftLabel,
  viewText,
  viewLabel,
  hideText,
  hideLabel,
  edit,
  labels,
  titles,
}: {
  text: string;
  draftLabel: string;
  viewText: string;
  viewLabel: string;
  hideText: string;
  hideLabel: string;
  edit: ReactNode;
  labels: NoteLabelSets;
  titles: NoteBlockTitles;
}) {
  const [open, setOpen] = useState(false);
  const id = useId();

  return (
    <div className="flex min-w-0 flex-col gap-3">
      <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
        <Badge tone="neutral">{draftLabel}</Badge>
        {open ? null : <span dir="auto" className="order-last line-clamp-3 basis-full rounded-md border border-border bg-band px-3 py-2 text-[15px] leading-relaxed text-foreground [overflow-wrap:anywhere]">{firstSentence(text)}</span>}
        <span className="ms-auto flex shrink-0 items-center gap-2">
          <CaseTextButton expanded={open} controls={open ? id : undefined} label={open ? hideLabel : viewLabel} onClick={() => setOpen((value) => !value)}>
            {open ? hideText : viewText}
          </CaseTextButton>
          {edit}
        </span>
      </div>
      {open ? (
        <div id={id}>
          <CaseNoteText text={text} labels={labels} titles={titles} clamp={false} />
        </div>
      ) : null}
    </div>
  );
}

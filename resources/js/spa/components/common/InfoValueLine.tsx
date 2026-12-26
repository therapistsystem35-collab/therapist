import type { ReactNode } from 'react';
import { useWriteLock } from '@/components/common/readOnly';

/*
 * Pieces for a list value inside an InfoGroup row (the patient profile's Contact → Guardian):
 * one line per entry and the small text actions under them ("+ Add guardian", "+2 more").
 */

/** The record pages' value link look (InlineLink variant="info") on a button. 44px tall below 768px. */
const TEXT_ACTION =
  'cursor-pointer border-0 bg-transparent p-0 text-start text-[13px] leading-[1.4] font-semibold text-primary transition-colors duration-150 ease-[ease] outline-none hover:text-primary-ink focus-visible:rounded-[2px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50 max-md:min-h-11';

/** A text button inside an InfoGroup value. `writes`: disabled once the account is read only. */
export function InfoTextAction({ writes = false, onClick, children }: { writes?: boolean; onClick: () => void; children: ReactNode }) {
  const lock = useWriteLock(writes);

  return <button type="button" className={TEXT_ACTION} {...lock} onClick={onClick}>{children}</button>;
}

/**
 * One entry: "Rana Khoury (Mother)  +961 71 111 333  ⋮". The title and note truncate first (the ellipsis follows the
 * title's own direction); when the box is too narrow for one line the detail wraps under the title, and the actions
 * always stay at the end.
 */
export function InfoValueLine({ title, note, detail, actions, testId }: {
  title: string;
  /** Muted, in parentheses after the title (a relationship). */
  note?: string;
  /** Kept whole, never truncated (a phone link). */
  detail?: ReactNode;
  /** A row menu (RowActions); pulled into the line height. */
  actions?: ReactNode;
  testId?: string;
}) {
  return (
    <div className="flex min-w-0 items-center gap-1.5" data-testid={testId}>
      <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
        <span dir="auto" className="max-w-full truncate" title={note ? `${title} (${note})` : title}>
          {title}
          {note ? <>{' '}<span className="font-normal text-muted-foreground">(<span dir="auto">{note}</span>)</span></> : null}
        </span>
        {detail ? <span className="shrink-0 whitespace-nowrap">{detail}</span> : null}
      </div>
      {actions ? <span className="-my-1.5 shrink-0">{actions}</span> : null}
    </div>
  );
}

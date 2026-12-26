import type { ReactNode } from 'react';

/*
 * The pieces around and inside the session exercises table: the footer under it (the pager and the rows-per-page
 * select, only when there is more than one page's worth), and the parts of a cell.
 */

/** Under the table: the pager and the "Rows" select, side by side, wrapping on narrow screens; page buttons are 44px targets below 1024px. */
export function ExercisesFooter({ children }: { children?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-tile pt-3 [&>nav]:w-auto [&>nav]:min-w-0 [&>nav]:flex-1 max-lg:[&_[data-slot=pagination-item]_button]:min-h-11 max-lg:[&_[data-slot=pagination-item]_button]:min-w-11">
      {children}
    </div>
  );
}

/** The "Rows" label and its select. */
export function RowsPerPage({ children }: { children?: ReactNode }) {
  return <div className="inline-flex items-center gap-2 text-[13px] text-muted-foreground [&_[data-slot=native-select]]:min-w-[4.5rem]">{children}</div>;
}

/** The exercise's name on one line while the column has room, with its body area after it in small muted text. */
export function CellName({ children }: { children?: ReactNode }) {
  return <span className="font-medium text-foreground">{children}</span>;
}

export function CellMeta({ children }: { children?: ReactNode }) {
  return <span className="ms-1.5 text-[11px] text-muted-foreground">{children}</span>;
}

/** A small badge after the name and meta (Homework / In clinic). */
export function CellBadge({ children }: { children?: ReactNode }) {
  return <span className="ms-1.5 inline-block align-middle">{children}</span>;
}

/** A second line under a value (how often, which side). */
export function CellSubline({ children }: { children?: ReactNode }) {
  return <span className="block text-xs text-muted-foreground">{children}</span>;
}

/** The inline editing controls that sit side by side in a table row (times a day, days a week, side). */
export function InlineFields({ children }: { children?: ReactNode }) {
  return <div className="flex flex-wrap items-start gap-2 [&>*]:w-40 max-lg:[&>*]:w-full">{children}</div>;
}

/** One inline editing control with its name above it (the control keeps its own accessible name). */
export function InlineField({ label, children }: { label: string; children?: ReactNode }) {
  return (
    <div>
      <span aria-hidden="true" className="mb-1 block text-start text-xs font-medium text-muted-foreground">{label}</span>
      {children}
    </div>
  );
}

import type { ReactNode } from 'react';

/*
 * The bars around the session exercises table (Filament .psd-exercises-toolbar / .psd-exercises-pagination): a count with the
 * rows-per-page select above it (stacked under 640px), the pager under it, and the padded empty state.
 */

export function ExercisesToolbar({ children }: { children?: ReactNode }) {
  return <div className="flex items-center justify-between gap-4 border-b border-tile bg-card px-6 py-3.5 max-sm:flex-col max-sm:items-stretch max-sm:p-4">{children}</div>;
}

/** The count text on the start side of the toolbar (13px, gray). */
export function ExercisesCount({ children }: { children?: ReactNode }) {
  return <p className="m-0 text-[13px] text-muted-foreground">{children}</p>;
}

/** The "Rows" label and its select, on the end side. */
export function RowsPerPage({ children }: { children?: ReactNode }) {
  return <div className="inline-flex items-center gap-2 text-[13px] text-muted-foreground max-sm:justify-between [&_[data-slot=native-select]]:min-w-[4.5rem]">{children}</div>;
}

export function ExercisesPager({ children }: { children?: ReactNode }) {
  return <div className="border-t border-tile bg-card p-4 md:px-6">{children}</div>;
}

export function ExercisesEmpty({ children }: { children?: ReactNode }) {
  return <div className="px-4 pt-5 pb-6 md:px-6 md:pt-7 md:pb-8">{children}</div>;
}

/** The pieces of a templates or exercises table cell: a bold name that cuts at 22rem, and a second line under a value. */
export function CellName({ title, children }: { title?: string; children?: ReactNode }) {
  return <span title={title} className="block max-w-[22rem] truncate font-semibold text-foreground max-lg:max-w-full">{children}</span>;
}

export function CellMeta({ children }: { children?: ReactNode }) {
  return <span className="ms-1.5 text-[11px] text-muted-foreground">{children}</span>;
}

export function CellSubline({ children }: { children?: ReactNode }) {
  return <span className="block text-xs text-muted-foreground">{children}</span>;
}

/** The inline editing controls that sit side by side in a table row (times a day, days a week, side). */
export function InlineFields({ children }: { children?: ReactNode }) {
  return <div className="flex flex-wrap items-start gap-2 [&>*]:w-40 max-lg:[&>*]:w-full">{children}</div>;
}

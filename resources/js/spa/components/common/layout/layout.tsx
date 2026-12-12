import type { ReactNode } from 'react';

const GAP = { '2': 'gap-2', '3': 'gap-3', '4': 'gap-4', '6': 'gap-6' } as const;

/** Vertical rhythm. Gap is a token step. */
export function Stack({ gap = '4', children }: { gap?: '2' | '3' | '4' | '6'; children?: ReactNode }) {
  return <div className={`flex flex-col ${GAP[gap]}`}>{children}</div>;
}

const GRID_GAP = { '3': 'gap-3', '4': 'gap-4' } as const;
const GRID_COLUMNS = { 2: 'sm:grid-cols-2', 3: 'sm:grid-cols-3', stepped: 'sm:grid-cols-2 lg:grid-cols-3' } as const;

/**
 * Two columns (or three with `columns={3}`) from the `4` spacing step, one column below 640px.
 * A child Field with `full` spans both columns of the two-column grid. `columns="stepped"` is two columns from 640px and three from
 * 1024px; `gap="3"` tightens the gap (a filter row).
 */
export function Grid({ columns = 2, gap = '4', children }: { columns?: 2 | 3 | 'stepped'; gap?: '3' | '4'; children?: ReactNode }) {
  return <div className={`grid grid-cols-1 ${GRID_GAP[gap]} ${GRID_COLUMNS[columns]}`}>{children}</div>;
}

/**
 * A wrapping row. The row owns the gap. `wide` opens the gap to 24px from 768px up (a group of actions); `label` names the row
 * for a screen reader.
 */
export function Cluster({ wide = false, label, children }: { wide?: boolean; label?: string; children?: ReactNode }) {
  return <div className={`flex flex-wrap items-center gap-2${wide ? ' md:gap-6' : ''}`} aria-label={label}>{children}</div>;
}

/** An inline row of an icon or value and its companion (a number and its edit button). `justify="end"` packs it to the end. */
export function Inline({ gap = '1', justify = 'start', children }: { gap?: '1' | '2'; justify?: 'start' | 'end'; children?: ReactNode }) {
  return <span className={`inline-flex items-center ${gap === '2' ? 'gap-2' : 'gap-1'}${justify === 'end' ? ' justify-end' : ''}`}>{children}</span>;
}

/** A line cut to one row with an ellipsis, at most `max` wide (14rem). */
export function Clipped({ max = '56', title, children }: { max?: '56'; title?: string; children?: ReactNode }) {
  return <span className={`block truncate ${max === '56' ? 'max-w-56' : ''}`} title={title}>{children}</span>;
}

/** A number in equal-width digits, at least 1.5rem wide so a column of one- and two-digit values lines up. */
export function Numeric({ children }: { children?: ReactNode }) {
  return <span className="min-w-6 tabular-nums">{children}</span>;
}

const PHONE_ORDER = { 1: 'max-md:order-1', 2: 'max-md:order-2', 3: 'max-md:order-3' } as const;

/** A page section that moves to place `phoneOrder` on phones (below 768px) and keeps its place above. `stack` adds a 12px gap between its children. */
export function OrderedSection({ phoneOrder, stack = false, labelledBy, children }: { phoneOrder: 1 | 2 | 3; stack?: boolean; labelledBy: string; children?: ReactNode }) {
  return <section className={`${stack ? 'flex flex-col gap-3 ' : ''}${PHONE_ORDER[phoneOrder]}`} aria-labelledby={labelledBy}>{children}</section>;
}

/** A filter in a filter row: the full row on a phone (the drawer), a fixed 14rem from `sm`, so a row of filters lines up. */
export function FilterSlot({ children }: { children?: ReactNode }) {
  return <div className="w-full min-w-0 sm:w-56">{children}</div>;
}

/** Moves a block of a flex column to its end on phones and tablets (the form's publish card goes under the fields). Desktop order is unchanged. */
export function PhoneLast({ children }: { children?: ReactNode }) {
  return <div className="max-lg:order-last">{children}</div>;
}

/** Two panels side by side from 1280px (a wide main column and a narrow one with `ratio="wide-narrow"`, equal columns otherwise); stacked below. */
export function SplitPanels({ ratio = 'equal', children }: { ratio?: 'equal' | 'wide-narrow'; children?: ReactNode }) {
  return <div className={`grid items-start gap-4 ${ratio === 'wide-narrow' ? 'xl:grid-cols-[2fr_1fr]' : 'xl:grid-cols-2'}`}>{children}</div>;
}

/** A block pushed to the inline end of its flex row, named for a screen reader (a summary beside a row of shortcuts). */
export function EndGroup({ label, busy, children }: { label: string; busy?: boolean; children?: ReactNode }) {
  return (
    <div className="ms-auto" role="group" aria-label={label} aria-busy={busy || undefined}>
      {children}
    </div>
  );
}

/** A title row: the label at the start, its value at the end, 14px semibold (a progress heading and its percentage). */
export function Spread({ children }: { children?: ReactNode }) {
  return <div className="flex items-center justify-between gap-3 text-sm font-semibold">{children}</div>;
}

/** A header action that fills the row on phones (its button stretches to it) and takes its own width from 1024px. */
export function FillOnPhone({ children }: { children?: ReactNode }) {
  return <span className="flex min-w-0 flex-1 *:w-full lg:flex-none lg:*:w-auto">{children}</span>;
}

/** A bare list (no bullets, margin or padding) laid out as a wrapping row of facts or a column of rows. */
export function PlainList({ layout = 'column', label, children }: { layout?: 'column' | 'wrap'; label?: string; children?: ReactNode }) {
  return (
    <ul aria-label={label} className={`m-0 flex list-none p-0 ${layout === 'wrap' ? 'flex-wrap gap-x-4 gap-y-1' : 'flex-col gap-2'}`}>
      {children}
    </ul>
  );
}

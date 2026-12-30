import { createElement, type KeyboardEvent, type ReactNode, type Ref } from 'react';
import { Button } from '@/components/common/Button';
import { Text } from '@/components/common/Text';
import { cn } from '@/lib/cn';

/*
 * Presentational parts of the case ISNCSCI tab (pages/physio/patients/case/isncsci): the score grid, the board that
 * holds the two grids around the body map, the map's frame, colour boxes and legend, the keypad bar, result tiles and
 * tables, and the warning that covers the tab on a case that is not a spinal cord injury. They take text and values
 * only; the page owns the exam. Colours are the `--isncsci-*` tokens (styles/chart-palette.css), the body map's own.
 */

/** A body map colour key ("0-1", "-2", "-") to its fill. */
const SWATCH: Record<string, string> = {
  '-': 'bg-(--isncsci-none)',
  '-0': 'bg-(--isncsci-one-0)',
  '-1': 'bg-(--isncsci-one-1)',
  '-2': 'bg-(--isncsci-one-2)',
  '0-0': 'bg-(--isncsci-0-0)',
  '0-1': 'bg-(--isncsci-0-1)',
  '0-2': 'bg-(--isncsci-0-2)',
  '1-1': 'bg-(--isncsci-1-1)',
  '1-2': 'bg-(--isncsci-1-2)',
  '2-2': 'bg-(--isncsci-2-2)',
};

/**
 * The two score grids with the body map between them: side by side from 1024px (the patient's right on the viewer's
 * left, whatever the reading direction), stacked below; from 1024px the map stays in view while the grids scroll.
 * `bar` floats centred at the bottom of the screen while the board is in view (it stays inside the board).
 * `boardRef` lets the page move focus between cells.
 */
export function IsncsciBoard({ boardRef, start, middle, end, bar }: { boardRef: Ref<HTMLDivElement>; start: ReactNode; middle: ReactNode; end: ReactNode; bar?: ReactNode }) {
  return (
    <div ref={boardRef} dir="ltr">
      <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-start">
        <div className="min-w-0">{start}</div>
        <div className="min-w-0 lg:sticky lg:top-32 lg:w-[260px]">{middle}</div>
        <div className="min-w-0">{end}</div>
      </div>
      {bar ? <div className="pointer-events-none sticky bottom-4 z-20 mt-4 flex justify-center">{bar}</div> : null}
    </div>
  );
}

/** One side's grid: a heading, then a level column and one narrow column per test (short label, full one on hover). */
export function IsncsciScoreTable({ title, columns, children }: { title: string; columns: { key: string; short: string; long: string }[]; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <Text as="h3" size="sm" weight="semibold">{title}</Text>
      <table className="mt-2 w-full table-fixed border-separate border-spacing-0" aria-label={title}>
        <colgroup>
          <col className="w-[44%]" />
          {columns.map((column) => <col key={column.key} />)}
        </colgroup>
        <thead>
          <tr>
            <th scope="col" className="pb-1" />
            {columns.map((column) => (
              <th key={column.key} scope="col" className="truncate pb-1 text-center text-xs font-medium text-muted-foreground">
                <abbr title={column.long} className="no-underline">{column.short}</abbr>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  );
}

/** A level's row: its name, and under it the key muscle on a motor row (those rows are shaded). */
export function IsncsciScoreRow({ level, muscle, children }: { level: string; muscle?: string; children: ReactNode }) {
  return (
    <tr className={cn(muscle !== undefined && 'bg-muted/40')}>
      <th scope="row" className="py-0.5 pe-1 text-start align-middle font-normal">
        <Text as="span" size="sm" weight="medium">{level}</Text>
        {muscle !== undefined ? <Text as="span" size="caption" tone="muted" truncate block>{muscle}</Text> : null}
      </th>
      {children}
    </tr>
  );
}

/** The gap where a row has no cell for a test (motor on a level without a key muscle). */
export function IsncsciNoCell() {
  return <td aria-hidden="true" />;
}

/**
 * One score cell: a button that takes focus (the page reads the keys typed on it). An empty cell is dashed with a dot,
 * so it never reads as 0 or NT; NT is muted and a marked score (* or **) is amber.
 */
export function IsncsciScoreCell({
  cellId,
  value,
  label,
  active,
  marked,
  readOnly,
  onFocus,
  onKeyDown,
}: {
  cellId: string;
  value: string;
  label: string;
  active: boolean;
  marked: boolean;
  readOnly: boolean;
  onFocus: () => void;
  onKeyDown: (event: KeyboardEvent<HTMLButtonElement>) => void;
}) {
  const empty = value === '';
  return (
    <td className="p-0.5 text-center">
      <button
        type="button"
        data-cell={cellId}
        aria-label={label}
        aria-pressed={active}
        aria-disabled={readOnly || undefined}
        onFocus={onFocus}
        onClick={onFocus}
        onKeyDown={onKeyDown}
        className={cn(
          'inline-flex h-8 w-full min-w-9 items-center justify-center rounded-md border text-sm font-semibold tabular-nums transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
          empty ? 'border-dashed border-border bg-transparent text-muted-foreground' : 'border-border bg-card text-foreground',
          value.startsWith('NT') && 'bg-muted text-muted-foreground',
          marked && 'text-warning',
          active && 'border-primary ring-2 ring-primary/40',
        )}
      >
        {empty ? <span aria-hidden="true" className="text-muted-foreground/60">{'·'}</span> : value}
      </button>
    </td>
  );
}

/** The body map element (a web component), on its own light surface whatever the theme. */
export function IsncsciDiagram({ hostRef, tag, label }: { hostRef: Ref<HTMLElement>; tag: string; label: string }) {
  return (
    <div className="mx-auto w-full max-w-[260px] rounded-lg bg-(--isncsci-none) p-2">
      {/* Sized from inside its shadow root (the page adds that style once the element is defined). */}
      {createElement(tag, { ref: hostRef, role: 'img', 'aria-label': label })}
    </div>
  );
}

/** The row under the map: one box per side, the patient's right on the viewer's left. */
export function IsncsciMapRow({ children }: { children: ReactNode }) {
  return <div className="flex w-full max-w-[260px] items-center justify-between gap-2">{children}</div>;
}

/** A level with no area on the map (S4-5): a box in that level's colour that picks it. */
export function IsncsciLevelBox({ color, label, onClick, children }: { color: string; label: string; onClick: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      title={label}
      className={cn('flex h-9 min-w-14 items-center justify-center rounded-md border border-border text-xs font-semibold text-neutral-900 shadow-xs focus-visible:outline-2 focus-visible:outline-ring', SWATCH[color] ?? SWATCH['-'])}
    >
      {children}
    </button>
  );
}

/** What each map colour means. */
export function IsncsciLegend({ title, items }: { title: string; items: { color: string; label: string }[] }) {
  return (
    <div className="w-full max-w-[260px]">
      <Text size="caption" weight="semibold">{title}</Text>
      <ul className="mt-1 grid gap-1">
        {items.map((item) => (
          <li key={item.color} className="flex items-center gap-2">
            <span aria-hidden="true" className={cn('size-3.5 shrink-0 rounded-sm border border-border', SWATCH[item.color] ?? SWATCH['-'])} />
            <Text as="span" size="caption" tone="muted">{item.label}</Text>
          </li>
        ))}
      </ul>
    </div>
  );
}

/**
 * The keypad for the selected cell: a floating pill (translucent, blurred) centred under the board. It wraps to a
 * rounded box on a narrow screen. Its content follows the page's reading direction.
 */
export function IsncsciKeypad({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div
      role="group"
      aria-label={label}
      dir="auto"
      className="pointer-events-auto flex max-w-full flex-wrap items-center justify-center gap-2 rounded-3xl border border-border/70 bg-card/60 px-4 py-2 shadow-lg backdrop-blur-md supports-[backdrop-filter]:bg-card/50 lg:rounded-full"
    >
      {children}
    </div>
  );
}

/** A keypad key: round, 44px on touch, and marked while it is the cell's score. */
export function IsncsciKey({ pressed, onClick, children }: { pressed: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <Button variant="outlined" size="md" touch aria-pressed={pressed} faceClassName="min-w-10 rounded-full aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-primary" onClick={onClick}>
      {children}
    </Button>
  );
}

/** A thin divider between groups of keypad controls. */
export function IsncsciKeypadDivider() {
  return <span aria-hidden="true" className="hidden h-6 w-px bg-border sm:block" />;
}

/** The selected cell's name at the start of the keypad. */
export function IsncsciKeypadTitle({ children }: { children: ReactNode }) {
  return <span className="px-1 text-sm font-semibold whitespace-nowrap text-foreground">{children}</span>;
}

/** A compact control (the marker select) inside the keypad. */
export function IsncsciKeypadControl({ children }: { children: ReactNode }) {
  return <div className="w-52 max-w-full">{children}</div>;
}

/** A headline result: its label over the value. */
export function IsncsciStat({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-lg border border-border bg-card p-3">
      <Text size="caption" tone="muted">{label}</Text>
      <Text size="xl" weight="semibold">{value}</Text>
    </div>
  );
}

/**
 * A small results table: a title, column headings and rows of a label and values. `scroll` lets a wide table scroll
 * inside itself on a phone instead of widening the page.
 */
export function IsncsciTable({ title, columns, rows, scroll = false }: { title?: string; columns: ReactNode[]; rows: { key: string; label: string; cells: ReactNode[] }[]; scroll?: boolean }) {
  return (
    <div className={cn('min-w-0', scroll && 'overflow-x-auto')}>
      {title ? <Text size="sm" weight="semibold">{title}</Text> : null}
      <table className={cn('mt-1 w-full text-sm', scroll && 'min-w-[28rem]')}>
        <thead>
          <tr className="text-xs text-muted-foreground">
            <th scope="col" className="py-1.5 text-start font-medium" />
            {columns.map((column, index) => <th key={index} scope="col" className="py-1.5 text-start font-medium">{column}</th>)}
          </tr>
        </thead>
        <tbody className="divide-y divide-border/60">
          {rows.map((row) => (
            <tr key={row.key}>
              <th scope="row" className="py-1.5 text-start font-normal text-muted-foreground">{row.label}</th>
              {row.cells.map((cell, index) => <td key={index} className="py-1.5 font-semibold tabular-nums">{cell}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/**
 * Covers its content with a warning and a Skip button in the middle while `active`; the content behind is inert.
 * Only a warning: Skip uncovers the content for normal use.
 */
export function IsncsciWarningOverlay({
  active,
  title,
  body,
  note,
  skipLabel,
  onSkip,
  children,
}: {
  active: boolean;
  title: string;
  body: string;
  note: string;
  skipLabel: string;
  onSkip: () => void;
  children: ReactNode;
}) {
  return (
    <div className="relative min-h-[24rem]">
      <div inert={active || undefined} aria-hidden={active || undefined}>{children}</div>
      {active ? (
        <div className="absolute inset-0 z-10 flex items-start justify-center rounded-xl bg-background/70 p-4 pt-16 backdrop-blur-[2px]">
          <div role="alertdialog" aria-labelledby="isncsci-warn-title" aria-describedby="isncsci-warn-body" className="grid max-w-md gap-3 rounded-xl border border-warning/40 bg-card p-5 text-center shadow-lg">
            <Text as="h2" id="isncsci-warn-title" size="base" weight="semibold">{title}</Text>
            <Text id="isncsci-warn-body" size="sm" tone="muted">{body}</Text>
            <Text size="sm" tone="muted">{note}</Text>
            <div className="flex justify-center">
              <Button variant="primary" onClick={onSkip}>{skipLabel}</Button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}

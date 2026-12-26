import { caseAction } from '@/components/common/casepage/CaseControls';
import { useWriteLock } from '@/components/common/readOnly';
import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { FileTypeMark, fileKindFromName } from '@/components/common/FileTypeMark';
import { SEVERITY_DOT } from './severity';
import { ChevronRightIcon, ClipboardListIcon, Icon, PencilIcon, type IconComponent } from '@/components/common/icons';

/*
 * Read-mode pieces of the tabbed case page: the tab grid, plain label-over-value fields, the one-line "N fields empty"
 * row, the to-do list and the inline link action. Cards are the common `Card`
 * (components/common/Card.tsx, `divided={false}`): it already has an h2 title, end-side header actions and the app's
 * surface, so there is no case-specific card. Tokens and logical properties only.
 */

function hasContent(node: ReactNode): boolean {
  return node !== undefined && node !== null && node !== false && node !== '';
}

/**
 * A card's one Edit action: a quiet button with a pencil, the visible text (`children`, "Edit") and an accessible
 * `label` naming what it edits ("Edit notes"), which starts with the visible text. 44px target below 1024px.
 * Keeps the card's padding (no `trailing`), so the control is not flush with the section wall on hover.
 */
export function CaseEditButton({ label, onClick, children }: { label: string; onClick: () => void; children: ReactNode }) {
  return (
    <Button writes variant="ghost" size="record" faceClassName={caseAction} type="button" aria-label={label} icon={<Icon icon={PencilIcon} />} onClick={onClick}>
      {children}
    </Button>
  );
}

const GRID = {
  'main-side': {
    lg: 'grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]',
    xl: 'grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]',
  },
  'two-thirds': {
    lg: 'grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
    xl: 'grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
  },
} as const;

/**
 * Every tab's layout, at the full content width, cards 16px apart. With `side`: from `from` (1024px `lg`, the default,
 * or 1280px `xl`) a wide `main` column and a narrow `side` column (at least 16rem), or with `split="two-thirds"` a two-thirds and a one-third column (both can shrink), each stacking its own cards; below, one column, `main` then `side`. `split="rail"` ignores `from`: `side`
 * is a fixed 20rem column beside `main` once the tab itself is at least 68rem wide (a container query, so an open or
 * collapsed sidebar counts), which leaves a table in `main` room for its free column. Without `side`, one column.
 * For a different single-column order, pass every card in `main` in that order and leave `side` out.
 */
export function CaseTabGrid({
  main,
  side,
  from = 'lg',
  split = 'main-side',
  stickyRail = false,
}: {
  main: ReactNode;
  side?: ReactNode;
  from?: 'lg' | 'xl';
  split?: 'main-side' | 'two-thirds' | 'rail';
  /** Pin the rail below the measured case header, tab bar and panel gap only when columns are side by side. */
  stickyRail?: boolean;
}) {
  const hasSide = hasContent(side);
  const railPosition = split === 'rail' && stickyRail
    ? '@min-[68rem]:sticky @min-[68rem]:top-[calc(var(--sticky-header-h,0px)+3.75rem+1px)]'
    : '';
  const columns = (
    <>
      <div className="flex min-w-0 flex-col gap-4">{main}</div>
      {hasSide ? <div className={`flex min-w-0 flex-col gap-4 ${railPosition}`}>{side}</div> : null}
    </>
  );

  if (hasSide && split === 'rail') {
    return (
      <div className="@container">
        <div className="grid grid-cols-1 items-start gap-4 @min-[68rem]:grid-cols-[minmax(0,1fr)_20rem]">{columns}</div>
      </div>
    );
  }

  return <div className={hasSide && split !== 'rail' ? GRID[split][from] : 'grid grid-cols-1 gap-4'}>{columns}</div>;
}

/**
 * The muted one-liner that stands in for empty values ("3 fields empty", "No sessions yet"), with an optional inline
 * action ("Add"). The action is a 44px target below 1024px. `actionLabel` is its accessible name when the visible text
 * alone is too short to say what it adds; it should start with the visible text.
 */
export function CaseEmptyLine({
  children,
  action,
  actionLabel,
  onAction,
  writes = true,
}: {
  children: ReactNode;
  action?: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
  /** The action adds or edits (the default); false for one that only goes somewhere. */
  writes?: boolean;
}) {
  const hasAction = hasContent(action) && onAction !== undefined;

  return (
    <p className="m-0 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm leading-normal text-muted-foreground">
      <span className="min-w-0">{children}</span>
      {hasAction ? (
        <CaseLinkButton writes={writes} label={actionLabel} onClick={onAction}>
          {action}
        </CaseLinkButton>
      ) : null}
    </p>
  );
}

/** A card title with a 32px brand icon well before it, for `Card`'s `header` slot. */
export function CaseCardTitle({ icon, children }: { icon: IconComponent; children: ReactNode }) {
  return (
    <div className="flex min-w-0 items-center gap-3">
      <span aria-hidden="true" className="inline-flex size-8 shrink-0 items-center justify-center rounded-sm bg-primary-soft text-primary">
        <Icon icon={icon} />
      </span>
      <h2 className="min-w-0 text-section-title leading-snug font-semibold">{children}</h2>
    </div>
  );
}

/** A small muted inline label before a value ("Pain" before a before/after figure); hidden from screen readers, the value names itself. */
export function CaseInlineLabel({ children }: { children: ReactNode }) {
  return (
    <span aria-hidden="true" className="text-label font-medium text-muted-foreground">
      {children}
    </span>
  );
}

/** The pain map's severity breakdown: one line per severity with its colour dot, label and point count. */
export function PainMapSeverityLegend({ items }: { items: Array<{ severity: string; label: string; count: number }> }) {
  return (
    <span className="flex flex-col gap-1">
      {items.map(({ severity, label, count }) => (
        <span key={severity} className="inline-flex items-center gap-1.5 text-xs text-foreground">
          <span aria-hidden="true" className={`size-2 shrink-0 rounded-full ${SEVERITY_DOT[severity]}`} />
          <span>{label}</span>
          <span className="tabular-nums text-muted-foreground">{count}</span>
        </span>
      ))}
    </span>
  );
}

const TILE_COLUMNS = {
  2: 'grid-cols-1 sm:grid-cols-2',
  3: 'grid-cols-1 sm:grid-cols-3',
  4: 'grid-cols-2 sm:grid-cols-4',
} as const;

/** Fact tiles side by side from 640px (a `<dl>`); `CaseFactTile` sits inside it. `columns`: how many across from 640px (default 2). */
export function CaseTileGrid({ columns = 2, children }: { columns?: keyof typeof TILE_COLUMNS; children?: ReactNode }) {
  return <dl className={`m-0 grid gap-3 ${TILE_COLUMNS[columns]}`}>{children}</dl>;
}

/** A short fact in a quiet tile: label over value. `stat` sets the value large and bold, for a number ("3 kg"). */
export function CaseFactTile({ label, stat = false, children }: { label: ReactNode; stat?: boolean; children?: ReactNode }) {
  return (
    <div data-slot="case-fact-tile" className="min-w-0 rounded-lg border bg-tile px-3 py-2.5">
      <dt className="text-label font-medium text-muted-foreground">{label}</dt>
      <dd className={stat ? 'm-0 mt-0.5 text-base leading-normal font-semibold text-foreground tabular-nums [overflow-wrap:anywhere]' : 'm-0 mt-0.5 text-sm leading-normal font-medium text-foreground [overflow-wrap:anywhere]'}>{children}</dd>
    </div>
  );
}

/** The headline value of a card in a blue info callout (a `<dl>` of one). */
export function CaseHighlightField({ label, children }: { label: ReactNode; children?: ReactNode }) {
  return (
    <dl className="m-0">
      <div data-slot="case-highlight" className="min-w-0 rounded-lg border border-soft-info-border bg-soft-info px-3 py-2.5">
        <dt className="text-label font-semibold text-primary-ink">{label}</dt>
        <dd className="m-0 mt-0.5 text-sm leading-normal whitespace-pre-wrap text-foreground [overflow-wrap:anywhere]">{children}</dd>
      </div>
    </dl>
  );
}

/** "N fields empty" as a warning badge (the text carries the meaning, plus a dot), then the optional inline action ("Add"). */
export function CaseMissingLine({
  children,
  action,
  actionLabel,
  onAction,
}: {
  children: ReactNode;
  action?: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
}) {
  const hasAction = hasContent(action) && onAction !== undefined;

  return (
    <p className="m-0 flex flex-wrap items-center gap-x-3 gap-y-1">
      <Badge tone="warning" appearance="record" dot>{children}</Badge>
      {hasAction ? (
        <CaseLinkButton writes label={actionLabel} onClick={onAction}>
          {action}
        </CaseLinkButton>
      ) : null}
    </p>
  );
}

/** A `CaseEmptyLine` placed 8px under the hint above it in a modal section (Close case: "Write discharge summary first"). */
export function CaseModalEmptyLine({ children, action, onAction }: { children: ReactNode; action: ReactNode; onAction: () => void }) {
  return (
    <div className="mt-2">
      <CaseEmptyLine action={action} onAction={onAction}>
        {children}
      </CaseEmptyLine>
    </div>
  );
}

/** A short to-do list (the Overview's To do card): one item per line, 8px apart, no bullets. */
export function CaseTodoList({ children }: { children?: ReactNode }) {
  return <ul className="m-0 flex list-none flex-col gap-2 p-0">{children}</ul>;
}

/** One item of a `CaseTodoList`: a full-width action row (clipboard, label, chevron that mirrors in RTL). */
export function CaseTodoItem({ onClick, children, writes = false }: { onClick: () => void; children?: ReactNode; writes?: boolean }) {
  const lock = useWriteLock(writes);

  return (
    <li>
      <button
        type="button"
        onClick={onClick}
        {...lock}
        className="disabled:cursor-not-allowed disabled:opacity-55 -mx-2 flex min-h-9 w-[calc(100%+1rem)] cursor-pointer items-center gap-2 rounded-sm border-0 bg-transparent px-2 py-2 text-start hover:bg-band focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:min-h-11"
      >
        <span className="inline-flex shrink-0 text-primary"><Icon icon={ClipboardListIcon} /></span>
        <span className="min-w-0 flex-1 text-start text-sm font-medium text-primary [overflow-wrap:anywhere]">{children}</span>
        <span className="inline-flex shrink-0 text-muted-foreground"><Icon icon={ChevronRightIcon} mirrored /></span>
      </button>
    </li>
  );
}

/** A file's name in a list cell, after its type mark; one line, long names end in an ellipsis (full name on hover). */
export function CaseFileName({ name }: { name: string }) {
  return (
    <span className="flex w-full min-w-0 max-w-full items-center gap-2.5 overflow-hidden">
      <FileTypeMark kind={fileKindFromName(name)} />
      <span className="min-w-0 flex-1 truncate font-medium text-foreground" title={name}>{name}</span>
    </span>
  );
}

/**
 * An inline text action that reads as a link ("Add", "2 assessments to fill"): primary, underlined on hover, a 44px
 * target below 1024px. `label` is its accessible name when the visible text alone is too short; it should start with
 * the visible text.
 */
export function CaseLinkButton({ label, onClick, children, writes = false }: { label?: string; onClick: () => void; children: ReactNode; writes?: boolean }) {
  const lock = useWriteLock(writes);

  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      {...lock}
      className="disabled:cursor-not-allowed disabled:opacity-55 inline-flex cursor-pointer items-center border-0 bg-transparent p-0 text-start text-sm font-medium text-primary underline-offset-2 [overflow-wrap:anywhere] hover:underline focus-visible:shadow-focus max-lg:min-h-11 max-lg:min-w-11"
    >
      {children}
    </button>
  );
}

/** The pain map thumbnail button: the body chart on the start side; the caption and `details` (a severity breakdown) beside it. */
export function PainMapThumbButton({
  label,
  caption,
  onClick,
  details,
  children,
}: {
  label: string;
  caption: string;
  onClick: () => void;
  details?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <button type="button" aria-label={label} onClick={onClick} className="flex w-full cursor-pointer flex-wrap items-center gap-3 border-0 bg-transparent p-0 text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
      <span aria-hidden="true" className="block w-[100px] max-w-full">
        {children}
      </span>
      <span className="flex min-w-0 flex-col gap-1.5">
        <span className="text-xs text-muted-foreground">{caption}</span>
        {details}
      </span>
    </button>
  );
}

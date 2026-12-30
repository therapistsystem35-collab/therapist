import { useWriteLock } from '@/components/common/readOnly';
import { createContext, useContext, useId, useLayoutEffect, useRef, useState, type MouseEvent, type ReactNode, type RefObject } from 'react';
import { Table as TablePrimitive, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/cn';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { intlLocale } from '@/lib/dates/format';
import { EmptyState } from './EmptyState';
import type { IconComponent } from './icons';

/*
 * The physio Health Profile's record card and inline-edit table (Filament medical-history.blade.php and the
 * partials/medical-history/*-body views; public/css/filament/Physio/Patient/patientMedicalHistory.css,
 * patientCaseDetail.css .pcd-btn / .pcd-row-actions and mobile-flow.css .patient-mobile-table on origin/main).
 *
 * - RecordTableCard: white bordered card (12px radius, 20px 24px), an uppercase 14px semibold title on the start
 *   side and the primary action on the end side (.mh-card / .mh-card-head / .mh-section-label). `flush` is the
 *   documents card: no side or bottom padding, the table runs edge to edge.
 * - RecordTable: the table always draws its header row, even with no rows. `records` is .mh-table (11px caps faint
 *   headers, 13px cells 10px 12px, top aligned, the actions column ruled off on the end side); `documents` is
 *   .doc-table (headers on the band, ink coloured, 14px 12px middle aligned cells, 24px in on the first column).
 *   Below 1024px every row becomes a bordered card of labelled cells (mobile-flow.css): pass each cell its `label`.
 * - RecordTableRow `state`: `add` (subtle fill, 3px primary bar on the start edge), `edit` (band fill),
 *   `delete` (rose tint), `view`.
 * - RecordTableEmpty: the empty row (centred EmptyState across every column); RecordTableQuickAdd: the dashed
 *   footer with the centred "+ Add …" text button; RecordTableField: an inline control with its error and the
 *   "0 / 2,000" counter (.mh-field-stack, x-ui.char-limit-hint); RecordTableButton: the compact row buttons
 *   (.pcd-btn--compact: primary-sm, ghost, danger-solid, ghost in red); RecordTablePanel: the inline upload panel.
 */

type Tone = 'records' | 'documents';

/*
 * Production only ships the `w-10` utility (responsive-utils.css): the records table's `w-[180px]` … `w-[190px]` heads
 * are never compiled, so under `table-layout: fixed` at 100% the other columns share what the 40px index leaves equally.
 * The health profile applies only the index width to records; the documents table (auto layout) sizes its actions
 * column for four 32px outlined squares (View, Download, Edit, Delete: 4 x 32 + 3 x 6 gap + 24 padding = 170px). The case page sizes every column but one (`number` … `icon-actions`), so its unsized column (the
 * name) takes the free width: `count` for a small number (sets), `icon-actions` for two 36px outlined squares
 * (`icon-actions-3` for three: View, Download, Delete on the case files).
 */
export type RecordTableWidth = 'index' | 'number' | 'count' | 'date' | 'short' | 'actions' | 'row-actions' | 'icon-actions' | 'icon-actions-3' | 'doc-actions';

const WIDTH: Record<RecordTableWidth, string> = {
  index: 'w-10',
  number: 'w-12 whitespace-nowrap',
  count: 'w-20',
  date: 'w-[8.5rem]',
  short: 'w-24',
  actions: 'w-44',
  'row-actions': 'w-[13.5rem]',
  'icon-actions': 'w-28',
  'icon-actions-3': 'w-40',
  'doc-actions': 'w-[170px]',
};

/*
 * `hideBelow`: `xl` hides a column from 1024px to 1279px (the viewport). The `@…` values hide it from 1024px while
 * the table's own width (a container query: an open sidebar or a split view counts) is under 42rem (`@2xl`), 48rem
 * (`@3xl`) or 64rem (`@5xl`); the row then shows the value in its name cell with `RecordTableFolded`. Phones show
 * every cell either way.
 */
export type RecordTableHide = 'xl' | '@2xl' | '@3xl' | '@5xl';

const HIDE: Record<RecordTableHide, string> = {
  xl: 'lg:max-xl:hidden',
  '@2xl': 'lg:@max-2xl:hidden',
  '@3xl': 'lg:@max-3xl:hidden',
  '@5xl': 'lg:@max-5xl:hidden',
};

/* Where a hidden column's value shows instead: only from 1024px, and only while the column is hidden. */
export type RecordTableFold = Exclude<RecordTableHide, 'xl'>;

const FOLDED_INLINE: Record<RecordTableFold, string> = {
  '@2xl': 'hidden lg:@max-2xl:inline',
  '@3xl': 'hidden lg:@max-3xl:inline',
  '@5xl': 'hidden lg:@max-5xl:inline',
};

const FOLDED_BLOCK: Record<RecordTableFold, string> = {
  '@2xl': 'hidden lg:@max-2xl:block',
  '@3xl': 'hidden lg:@max-3xl:block',
  '@5xl': 'hidden lg:@max-5xl:block',
};

/* The container sizes behind the `@…` tiers, in rem (Tailwind's @2xl, @3xl, @5xl). */
const FOLD_REM: Record<RecordTableFold, number> = { '@2xl': 42, '@3xl': 48, '@5xl': 64 };

/*
 * How many container-hidden columns the table drops right now. A spanning cell (`span`, the empty row) covers every
 * column, hidden ones included, so it gives up that many: a colspan past the visible columns would add empty columns
 * that squeeze the free one. Measured as the CSS decides it: from 1024px, the wrapper's width against each tier.
 */
function useFoldedCount(ref: RefObject<HTMLDivElement | null>, columns: RecordTableColumn[]): number {
  const [count, setCount] = useState(0);
  const tiers = columns.flatMap((column) => (column.hideBelow !== undefined && column.hideBelow !== 'xl' ? [column.hideBelow] : [])).join(',');

  useLayoutEffect(() => {
    const element = ref.current;
    if (element === null || tiers === '' || typeof ResizeObserver === 'undefined' || typeof window.matchMedia !== 'function') {
      return undefined;
    }
    const wide = window.matchMedia('(min-width: 64rem)');
    const measure = () => {
      const width = element.getBoundingClientRect().width;
      const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
      const hidden = wide.matches && width > 0 ? tiers.split(',').filter((tier) => width < FOLD_REM[tier as RecordTableFold] * rem).length : 0;
      setCount(hidden);
    };
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    wide.addEventListener('change', measure);

    return () => {
      observer.disconnect();
      wide.removeEventListener('change', measure);
    };
  }, [ref, tiers]);

  return count;
}

const FoldedContext = createContext(0);

const spanOf = (span: number | undefined, folded: number) => (span === undefined ? undefined : Math.max(1, span - folded));

export interface RecordTableColumn {
  key: string;
  /** Header text. Leave empty for the actions column (production draws no header there). */
  header: ReactNode;
  width?: RecordTableWidth;
  /**
   * `xl`: hidden from 1024px to 1279px (the documents' Size column, `hidden xl:table-cell`). `@2xl` / `@3xl` / `@5xl`:
   * hidden from 1024px while the table is narrower than 42 / 48 / 64rem. Phones show every cell.
   */
  hideBelow?: RecordTableHide;
}

const ToneContext = createContext<Tone>('records');
const StateContext = createContext<RecordTableRowState>('view');


/* Below 1024px (mobile-flow.css .patient-mobile-table): the table, body and rows become blocks and grids. */
const PHONE_TABLE = 'max-lg:block max-lg:w-full max-lg:min-w-0 max-lg:table-auto';
const PHONE_HEAD = 'max-lg:sr-only';
const PHONE_BODY = 'max-lg:grid max-lg:gap-3 max-lg:[&_tr:last-child]:border';
const PHONE_ROW = 'max-lg:grid max-lg:grid-cols-1 max-lg:rounded-[10px] max-lg:border max-lg:border-border max-lg:bg-card max-lg:p-2';
const PHONE_CELL = 'max-lg:block max-lg:w-auto max-lg:max-w-full max-lg:min-w-0 max-lg:border-0 max-lg:p-2 max-lg:whitespace-normal max-lg:[overflow-wrap:anywhere]';
const PHONE_LABEL =
  'max-lg:before:mb-1 max-lg:before:block max-lg:before:text-xs max-lg:before:font-semibold max-lg:before:text-muted-foreground max-lg:before:content-[attr(data-label)]';

const HEAD = {
  records: 'h-auto border-b border-muted px-3 py-2 text-start text-[11px] font-semibold tracking-[0.05em] whitespace-nowrap text-faint-foreground uppercase last:border-s last:ps-5 last:text-end dark:border-border',
  documents: 'h-auto border-b border-muted bg-band px-3 py-2.5 text-start text-[11px] font-semibold tracking-[0.05em] whitespace-normal text-foreground uppercase first:ps-6 dark:border-border',
} as const;

const CELL = {
  records:
    'border-b border-muted px-3 py-2.5 align-top text-[13px] whitespace-normal break-words group-last/row:border-b-0 group-hover/row:bg-band last:border-s last:ps-5 last:text-end group-hover/row:last:border-s-border dark:border-border',
  documents: 'border-b border-muted px-3 py-3.5 align-middle text-[13px] whitespace-normal group-hover/row:bg-band first:ps-6 dark:border-border',
} as const;

const ROW_STATE = {
  view: '',
  edit: 'lg:bg-band/80',
  add: 'lg:bg-subtle [&>td:first-child]:shadow-[inset_3px_0_0_var(--primary)] rtl:[&>td:first-child]:shadow-[inset_-3px_0_0_var(--primary)]',
  delete: 'lg:bg-destructive/5',
  selected: 'bg-subtle [&>td:first-child]:shadow-[inset_3px_0_0_var(--primary)] rtl:[&>td:first-child]:shadow-[inset_-3px_0_0_var(--primary)]',
} as const;

export type RecordTableRowState = keyof typeof ROW_STATE;

export function RecordTableCard({
  title,
  action,
  flush = false,
  pagination,
  footer,
  children,
}: {
  /** The uppercase card title ("Chronic Conditions"). */
  title: ReactNode;
  /** The end-side header action (the primary "+ Add …" button). */
  action?: ReactNode;
  /** The documents card: the body runs edge to edge (no side or bottom padding). */
  flush?: boolean;
  /** The quick-add footer under the table. */
  footer?: ReactNode;
  /** The pager, 14px under the table (.mh-table-pagination). */
  pagination?: ReactNode;
  children?: ReactNode;
}) {
  const headingId = useId();

  return (
    <section aria-labelledby={headingId} className={cn('rounded-lg border border-border bg-card pt-5 text-card-foreground', flush ? 'overflow-hidden' : 'px-6 pb-5')}>
      <div className={cn('mb-4 flex flex-wrap items-center justify-between gap-3 max-md:flex-nowrap', flush && 'px-6')}>
        <h2 id={headingId} className="m-0 inline-flex min-w-0 items-center gap-2.5 text-sm font-semibold tracking-[0.02em] text-foreground uppercase">
          {title}
        </h2>
        {action !== undefined && action !== null ? <div className="shrink-0">{action}</div> : null}
      </div>
      {children}
      {footer}
      {pagination !== undefined && pagination !== null ? <div className="mt-3.5">{pagination}</div> : null}
    </section>
  );
}

export function RecordTable({
  columns,
  label,
  tone = 'records',
  children,
}: {
  columns: RecordTableColumn[];
  /** The table's accessible name ("Chronic Conditions"). */
  label: string;
  tone?: Tone;
  children?: ReactNode;
}) {
  const containerRef = useRef<HTMLDivElement>(null);
  const folded = useFoldedCount(containerRef, columns);
  const table = (
    <TablePrimitive aria-label={label} className={cn('border-collapse', tone === 'records' ? 'table-fixed' : 'min-w-[900px]', PHONE_TABLE)}>
      <TableHeader className={cn('[&_tr]:border-b-0', PHONE_HEAD)}>
        <TableRow className="border-b-0 hover:bg-transparent">
          {columns.map((column) => (
            <TableHead key={column.key} scope="col" className={cn(HEAD[tone], column.width !== undefined && WIDTH[column.width], column.hideBelow !== undefined && HIDE[column.hideBelow])}>
              {column.header}
            </TableHead>
          ))}
        </TableRow>
      </TableHeader>
      <TableBody className={PHONE_BODY}>{children}</TableBody>
    </TablePrimitive>
  );
  // Only a table with container-keyed columns becomes a size container (the health profile's tables stay as they are).
  const containerAware = columns.some((column) => column.hideBelow !== undefined && column.hideBelow !== 'xl');

  return (
    <ToneContext.Provider value={tone}>
      <FoldedContext.Provider value={folded}>
        {containerAware ? <div ref={containerRef} className="@container">{table}</div> : table}
      </FoldedContext.Provider>
    </ToneContext.Provider>
  );
}

/**
 * `onOpen` makes the whole row open its record on a click or tap (it shows a pointer and a hover band). Clicks on the
 * row's own controls (its buttons, links, fields) keep their own action. The row still needs an open button among its
 * actions: that is the keyboard and screen reader way in.
 */
export function RecordTableRow({ state = 'view', onOpen, children }: { state?: RecordTableRowState; onOpen?: () => void; children?: ReactNode }) {
  const open = onOpen
    ? (event: MouseEvent<HTMLTableRowElement>) => {
        if (event.target instanceof Element && event.target.closest('button, a, input, select, textarea, label, [role="button"]')) return;
        if (window.getSelection()?.toString()) return;
        onOpen();
      }
    : undefined;

  return (
    <StateContext.Provider value={state}>
      <TableRow
        data-state={state === 'view' ? undefined : state}
        data-opens={onOpen ? '' : undefined}
        onClick={open}
        className={cn('group/row lg:border-b-0 hover:bg-transparent', onOpen && 'cursor-pointer hover:bg-muted/50', ROW_STATE[state], PHONE_ROW)}
      >
        {children}
      </TableRow>
    </StateContext.Provider>
  );
}

export function RecordTableCell({
  label,
  span,
  tone = 'default',
  hideBelow,
  hideEmptyOnPhone = false,
  nowrap = false,
  children,
}: {
  /** The column name shown above the value on phones. Leave empty for a cell that spans a message. */
  label: string;
  /** Columns spanned, counting container-hidden ones: a spanning cell must cover every column a narrow table hides. */
  span?: number;
  /** `muted`: the row number; `caps`: the uppercase file type; `danger`: the delete question; `faint`: an empty value. */
  tone?: 'default' | 'muted' | 'caps' | 'danger' | 'faint';
  hideBelow?: RecordTableHide;
  /** Keep the value on one line (a `number` or `index` column: "#12"). */
  hideEmptyOnPhone?: boolean;
  nowrap?: boolean;
  children?: ReactNode;
}) {
  const tableTone = useContext(ToneContext);
  const folded = useContext(FoldedContext);

  return (
    <TableCell
      colSpan={spanOf(span, folded)}
      data-label={label}
      className={cn(
        CELL[tableTone],
        tone === 'muted' && 'text-muted-foreground tabular-nums',
        tone === 'caps' && 'uppercase',
        tone === 'faint' && 'text-faint-foreground',
        tone === 'danger' && (tableTone === 'documents' ? 'px-6 py-3 text-destructive' : 'text-destructive'),
        hideBelow !== undefined && HIDE[hideBelow],
        nowrap && 'lg:whitespace-nowrap',
        hideEmptyOnPhone && children === '' && 'max-lg:hidden!',
        PHONE_CELL,
        label !== '' && PHONE_LABEL,
      )}
    >
      {children}
    </TableCell>
  );
}

const ACTIONS_SPACING = { default: 'gap-1.5', comfortable: 'gap-2' } as const;

/**
 * The row's buttons: Save + Cancel, Delete + Cancel, or the medication rows' Edit + Delete (.pcd-row-actions).
 * `spacing="comfortable"` puts 8px between them (touch targets that need the 8px rule) instead of the default 6px.
 * `wrap`: the buttons wrap onto a second line when the column is narrower than them (an `icon-actions` column whose
 * edit row shows Save + Cancel). Default: one line from 1024px.
 */
export function RecordTableActions({ spacing = 'default', wrap = false, children }: { spacing?: keyof typeof ACTIONS_SPACING; wrap?: boolean; children?: ReactNode }) {
  return <div className={cn('inline-flex items-center justify-end max-lg:flex-wrap max-lg:justify-start', wrap && 'flex-wrap', ACTIONS_SPACING[spacing])}>{children}</div>;
}

/**
 * The values of the row's container-hidden columns, as one wrapping line under the name (from 1024px, while one of
 * them is hidden; phones show the cells themselves). Pass only `RecordTableFolded` children, and render it only when
 * at least one of them has a value.
 */
export function RecordTableFoldedLine({ children }: { children: ReactNode }) {
  return <span className="flex flex-wrap gap-x-3 text-xs text-muted-foreground max-lg:hidden">{children}</span>;
}

/**
 * One hidden column's value in the name cell: its `label` then the value ("Weight 2.5 kg"), shown exactly while the
 * column hidden with the same `below` is. `field`: the column's inline edit control instead (in the edit row's second
 * line), a block with the column name above it in place of the hidden header (the control keeps its own accessible name).
 */
export function RecordTableFolded({ below, label, field = false, children }: { below: RecordTableFold; label?: string; field?: boolean; children: ReactNode }) {
  if (field) {
    return (
      <div className={FOLDED_BLOCK[below]}>
        {label !== undefined ? <span aria-hidden="true" className="mb-1 block text-start text-xs font-medium text-muted-foreground">{label}</span> : null}
        {children}
      </div>
    );
  }

  return (
    <span className={cn(FOLDED_INLINE[below], 'min-w-0 [overflow-wrap:anywhere]')}>
      {label !== undefined ? <span className="font-medium">{label} </span> : null}
      {children}
    </span>
  );
}

/** The empty row: an EmptyState centred across every column. Under 1024px it is a bordered rounded card like the records (mobile-flow.css). */
export function RecordTableEmpty({ span, icon, title, description }: { span: number; icon?: IconComponent; title: ReactNode; description?: ReactNode }) {
  const folded = useContext(FoldedContext);

  return (
    <TableRow className={cn('lg:border-b-0 hover:bg-transparent', PHONE_ROW)}>
      <TableCell colSpan={spanOf(span, folded)} data-label="" className={cn('px-4 py-7 text-center align-middle whitespace-normal', PHONE_CELL)}>
        <EmptyState appearance="physio" title={title} description={description} icon={icon} size="compact" />
      </TableCell>
    </TableRow>
  );
}

/** The dashed footer under the table with the centred "+ Add …" text button (.mh-quick-add-footer / -inline). */
export function RecordTableQuickAdd({ label, onClick }: { label: string; onClick: () => void }) {
  return (
    <div className="mt-0.5 flex justify-center border-t border-dashed border-border px-3 pt-2.5 pb-1.5">
      <button
        type="button"
        onClick={onClick}
        aria-label={`+ ${label}`}
        data-record-add=""
        className="inline-flex min-h-7 cursor-pointer items-center justify-center gap-1 rounded-sm border-0 bg-transparent px-2.5 py-1 text-xs leading-[1.4] font-medium tracking-[0.01em] text-primary transition-[color,background-color] duration-150 ease-[ease] outline-none hover:bg-primary-soft hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:min-h-11 max-lg:min-w-11"
      >
        <span aria-hidden="true" className="text-[13px] leading-none font-semibold">+</span>
        {label}
      </button>
    </div>
  );
}

function formatCount(value: number, locale: string): string {
  return new Intl.NumberFormat(intlLocale(locale === 'ar' ? 'ar' : 'en')).format(value);
}

/*
 * Filament .mh-inp on the records tables' inline add / edit controls: 12px text, 6px 8px padding, 6px radius, and
 * under 1024px (mobile-flow.css) 44px tall with 16px text. Scoped to the field wrapper, so the global Input keeps its look.
 * The DatePicker's button sits in a Radix PopoverTrigger (asChild), which renames its data-slot to popover-trigger, so both are listed.
 */
const INLINE_CONTROL =
  '[&_input]:h-auto [&_input]:rounded-md [&_input]:px-2 [&_input]:py-1.5 [&_input]:text-xs [&_input]:leading-normal [&_input]:shadow-none [&_textarea]:rounded-md [&_textarea]:px-2 [&_textarea]:py-1.5 [&_textarea]:text-xs [&_textarea]:shadow-none [&_button[data-slot=button]]:h-auto [&_button[data-slot=button]]:rounded-md [&_button[data-slot=button]]:px-2 [&_button[data-slot=button]]:py-1.5 [&_button[data-slot=button]]:text-xs [&_button[data-slot=button]]:shadow-none max-lg:[&_input]:min-h-11 max-lg:[&_input]:text-base max-lg:[&_textarea]:min-h-11 max-lg:[&_textarea]:text-base max-lg:[&_button[data-slot=button]]:min-h-11 max-lg:[&_button[data-slot=button]]:text-base [&_button[data-slot=button]]:leading-normal [&_button[data-slot=popover-trigger]]:h-auto [&_button[data-slot=popover-trigger]]:rounded-md [&_button[data-slot=popover-trigger]]:px-2 [&_button[data-slot=popover-trigger]]:py-1.5 [&_button[data-slot=popover-trigger]]:text-xs [&_button[data-slot=popover-trigger]]:shadow-none max-lg:[&_button[data-slot=popover-trigger]]:min-h-11 max-lg:[&_button[data-slot=popover-trigger]]:text-base [&_button[data-slot=popover-trigger]]:leading-normal';

/**
 * An inline control in a table cell: the control, its error, then (with `max` and `count`) the "12 / 255" counter,
 * amber from 90% and red at the limit (x-ui.char-limit-hint). `suffix` sits after the control (the file extension).
 */
export function RecordTableField({
  error,
  count,
  max,
  suffix,
  children,
}: {
  error?: string | null;
  /** How many characters the control holds; with `max`, draws the counter. */
  count?: number;
  max?: number;
  suffix?: ReactNode;
  children: ReactNode;
}) {
  const { locale } = useLocale();
  const tone = useContext(ToneContext);
  const hasCounter = count !== undefined && max !== undefined;
  const limit = Math.max(1, max ?? 1);
  const atLimit = hasCounter && count >= limit;
  const nearLimit = hasCounter && !atLimit && count >= Math.floor(limit * 0.9);

  return (
    <div data-record-field="" className={cn('grid min-w-0 gap-1 max-lg:w-full', tone === 'records' && INLINE_CONTROL)}>
      {suffix !== undefined ? (
        <div className="flex min-w-0 items-center gap-1">
          {children}
          <span className="text-[13px] text-muted-foreground select-none">{suffix}</span>
        </div>
      ) : (
        children
      )}
      {error ? <p role="alert" className="m-0 text-[11px] text-destructive">{error}</p> : null}
      {hasCounter ? (
        <p aria-live="polite" className={cn('m-0 text-end text-[11px] text-muted-foreground', nearLimit && 'text-warning', atLimit && 'font-semibold text-destructive')}>
          {formatCount(count, locale)} / {formatCount(limit, locale)}
        </p>
      ) : null}
    </div>
  );
}

const BUTTON_TONE = {
  secondary: 'bg-muted text-control-foreground hover:bg-muted/70',
  primary: 'bg-primary text-primary-foreground hover:bg-primary/90',
  ghost: 'bg-transparent text-control-foreground hover:bg-muted',
  danger: 'bg-destructive text-destructive-foreground hover:bg-destructive/90',
  'ghost-danger': 'bg-transparent text-destructive hover:bg-destructive/5 hover:text-destructive/80',
} as const;

/** A compact row button (12px, 28px tall, 5px 12px, 8px radius; 44px tall on phones). */
export function RecordTableButton({
  tone = 'primary',
  busy = false,
  busyLabel,
  disabled = false,
  label,
  onClick,
  children,
  writes = false,
}: {
  writes?: boolean;
  tone?: keyof typeof BUTTON_TONE;
  busy?: boolean;
  busyLabel?: ReactNode;
  disabled?: boolean;
  /** The accessible name when the visible text is shared by every row ("Download report.pdf"); it should start with the visible text. */
  label?: string;
  onClick?: () => void;
  children: ReactNode;
}) {
  const lock = useWriteLock(writes, disabled || busy);

  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      {...lock}
      aria-busy={busy || undefined}
      className={cn(
        'inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-sm border-0 min-h-7 px-3 py-[5px] text-xs leading-none font-medium whitespace-nowrap transition-[background-color,color] duration-150 ease-[ease] outline-none focus-visible:shadow-focus disabled:pointer-events-none disabled:opacity-55 max-lg:min-h-11 max-lg:min-w-11 max-lg:whitespace-normal',
        BUTTON_TONE[tone],
      )}
    >
      {busy ? <Spinner className="size-3" /> : null}
      {busy && busyLabel !== undefined ? busyLabel : children}
    </button>
  );
}

/** The documents card's inline upload panel (.doc-upload-panel): a title, a two-column field grid, the actions. */
export function RecordTablePanel({ title, actions, children }: { title: ReactNode; actions: ReactNode; children: ReactNode }) {
  return (
    <div className="border-y border-muted bg-band px-6 py-5 dark:border-border">
      <p className="m-0 mb-4 text-[13px] font-medium text-foreground">{title}</p>
      <div className="mb-4 grid grid-cols-2 gap-4 max-md:grid-cols-1">{children}</div>
      <div className="flex flex-wrap justify-end gap-2.5 max-md:flex-col-reverse">{actions}</div>
    </div>
  );
}

const FILE_TONE = { pdf: 'text-destructive', image: 'text-primary-ink', file: 'text-faint-foreground' } as const;

/** The documents table's file cell: the type glyph and the name cut to 120px (.doc-file-cell / .doc-file-name). */
export function RecordFileName({ icon: Glyph, kind, name, title }: { icon: IconComponent; kind: keyof typeof FILE_TONE; name: string; title?: string }) {
  return (
    <div className="flex min-w-0 items-center gap-2.5">
      <Glyph aria-hidden="true" className={cn('size-5 shrink-0', FILE_TONE[kind])} />
      <p title={title} className="m-0 max-w-[120px] truncate text-[13px] font-medium text-foreground max-lg:max-w-full">
        {name}
      </p>
    </div>
  );
}

/** The documents table's grey category pill, cut to 120px (.doc-category-badge). */
export function RecordTag({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <span title={title} className="inline-block max-w-[120px] truncate rounded-full bg-muted px-2.5 py-[3px] align-middle text-[11px] font-medium text-control-foreground dark:border dark:border-border">
      {children}
    </span>
  );
}

/** True while the clamped element's text runs past its clamp (re-measured on resize and when `deps` change); paused while `open`. */
export function useClampOverflow(ref: RefObject<HTMLElement | null>, open: boolean, text: string | null | undefined): boolean {
  const [overflow, setOverflow] = useState(false);

  useLayoutEffect(() => {
    const element = ref.current;
    if (element === null || open) {
      return undefined;
    }
    const measure = () => setOverflow(element.scrollHeight > element.clientHeight + 1);
    measure();
    if (typeof ResizeObserver === 'undefined') {
      return undefined;
    }
    const observer = new ResizeObserver(measure);
    observer.observe(element);

    return () => observer.disconnect();
  }, [ref, open, text]);

  return overflow;
}

/**
 * A notes cell: two lines, then "Show more" / "Show less" when the text runs longer (x-ui.truncated-notes,
 * .mh-notes-preview). An empty value is a quiet dash.
 */
export function RecordNotes({ text }: { text: string | null }) {
  const { t } = useT();
  const ref = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
  const overflow = useClampOverflow(ref, open, text);

  if (text === null || text.trim() === '') {
    return <span className="block max-w-full text-muted-foreground">—</span>;
  }

  return (
    <div className="block max-w-full">
      <p ref={ref} className={cn('m-0 mb-0.5 break-words whitespace-normal', !open && 'line-clamp-2')}>{text}</p>
      {overflow || open ? (
        <button
          type="button"
          onClick={() => setOpen((value) => !value)}
          className="m-0 shrink-0 cursor-pointer border-0 bg-transparent p-0 text-[11px] font-semibold text-primary hover:underline"
        >
          {open ? t('kit.show_less') : t('kit.show_more')}
        </button>
      ) : null}
    </div>
  );
}

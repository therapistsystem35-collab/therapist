import { createContext, useContext, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Table as TablePrimitive, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/cn';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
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
 * Only the index width is applied to records; the documents table (auto layout) keeps its 130px actions column.
 */
export type RecordTableWidth = 'index' | 'doc-actions';

const WIDTH: Record<RecordTableWidth, string> = {
  index: 'w-10',
  'doc-actions': 'w-[130px]',
};

export interface RecordTableColumn {
  key: string;
  /** Header text. Leave empty for the actions column (production draws no header there). */
  header: ReactNode;
  width?: RecordTableWidth;
  /** `xl`: hidden from 1024px to 1279px (the documents' Size column, `hidden xl:table-cell`). Phones show every cell. */
  hideBelow?: 'xl';
}

const ToneContext = createContext<Tone>('records');
const StateContext = createContext<RecordTableRowState>('view');

const HIDE = 'lg:max-xl:hidden';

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
  return (
    <ToneContext.Provider value={tone}>
      <TablePrimitive aria-label={label} className={cn('border-collapse', tone === 'records' ? 'table-fixed' : 'min-w-[900px]', PHONE_TABLE)}>
        <TableHeader className={cn('[&_tr]:border-b-0', PHONE_HEAD)}>
          <TableRow className="border-b-0 hover:bg-transparent">
            {columns.map((column) => (
              <TableHead key={column.key} scope="col" className={cn(HEAD[tone], column.width !== undefined && WIDTH[column.width], column.hideBelow === 'xl' && HIDE)}>
                {column.header}
              </TableHead>
            ))}
          </TableRow>
        </TableHeader>
        <TableBody className={PHONE_BODY}>{children}</TableBody>
      </TablePrimitive>
    </ToneContext.Provider>
  );
}

export function RecordTableRow({ state = 'view', children }: { state?: RecordTableRowState; children?: ReactNode }) {
  return (
    <StateContext.Provider value={state}>
      <TableRow data-state={state === 'view' ? undefined : state} className={cn('group/row lg:border-b-0 hover:bg-transparent', ROW_STATE[state], PHONE_ROW)}>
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
  children,
}: {
  /** The column name shown above the value on phones. Leave empty for a cell that spans a message. */
  label: string;
  span?: number;
  /** `muted`: the row number; `caps`: the uppercase file type; `danger`: the delete question; `faint`: an empty value. */
  tone?: 'default' | 'muted' | 'caps' | 'danger' | 'faint';
  hideBelow?: 'xl';
  children?: ReactNode;
}) {
  const tableTone = useContext(ToneContext);

  return (
    <TableCell
      colSpan={span}
      data-label={label}
      className={cn(
        CELL[tableTone],
        tone === 'muted' && 'text-muted-foreground tabular-nums',
        tone === 'caps' && 'uppercase',
        tone === 'faint' && 'text-faint-foreground',
        tone === 'danger' && (tableTone === 'documents' ? 'px-6 py-3 text-destructive' : 'text-destructive'),
        hideBelow === 'xl' && HIDE,
        PHONE_CELL,
        label !== '' && PHONE_LABEL,
      )}
    >
      {children}
    </TableCell>
  );
}

/** The row's buttons: Save + Cancel, Delete + Cancel, or the medication rows' Edit + Delete (.pcd-row-actions). */
export function RecordTableActions({ children }: { children?: ReactNode }) {
  return <div className="inline-flex items-center justify-end gap-1.5 max-lg:flex-wrap max-lg:justify-start">{children}</div>;
}

/** The empty row: an EmptyState centred across every column. Under 1024px it is a bordered rounded card like the records (mobile-flow.css). */
export function RecordTableEmpty({ span, icon, title, description }: { span: number; icon?: IconComponent; title: ReactNode; description?: ReactNode }) {
  return (
    <TableRow className={cn('lg:border-b-0 hover:bg-transparent', PHONE_ROW)}>
      <TableCell colSpan={span} data-label="" className={cn('px-4 py-7 text-center align-middle whitespace-normal', PHONE_CELL)}>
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
  return new Intl.NumberFormat(locale === 'ar' ? 'ar-u-nu-arab' : 'en-US').format(value);
}

/*
 * Filament .mh-inp on the records tables' inline add / edit controls: 12px text, 6px 8px padding, 6px radius, and
 * under 1024px (mobile-flow.css) 44px tall with 16px text. Scoped to the field wrapper, so the global Input keeps its look.
 */
const INLINE_CONTROL =
  '[&_input]:h-auto [&_input]:rounded-md [&_input]:px-2 [&_input]:py-1.5 [&_input]:text-xs [&_input]:leading-normal [&_input]:shadow-none [&_textarea]:rounded-md [&_textarea]:px-2 [&_textarea]:py-1.5 [&_textarea]:text-xs [&_textarea]:shadow-none [&_button[data-slot=button]]:h-auto [&_button[data-slot=button]]:rounded-md [&_button[data-slot=button]]:px-2 [&_button[data-slot=button]]:py-1.5 [&_button[data-slot=button]]:text-xs [&_button[data-slot=button]]:shadow-none max-lg:[&_input]:min-h-11 max-lg:[&_input]:text-base max-lg:[&_textarea]:min-h-11 max-lg:[&_textarea]:text-base max-lg:[&_button[data-slot=button]]:min-h-11 max-lg:[&_button[data-slot=button]]:text-base';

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
  primary: 'bg-primary text-primary-foreground hover:bg-primary/90',
  ghost: 'bg-transparent text-muted-foreground hover:text-control-foreground',
  danger: 'bg-destructive text-destructive-foreground hover:bg-destructive/90',
  'ghost-danger': 'bg-transparent text-destructive hover:text-destructive/80',
} as const;

/** A compact row button (.pcd-btn.pcd-btn--compact: 11px, 5px 12px, 8px radius; 44px tall on phones). */
export function RecordTableButton({
  tone = 'primary',
  busy = false,
  busyLabel,
  disabled = false,
  onClick,
  children,
}: {
  tone?: keyof typeof BUTTON_TONE;
  busy?: boolean;
  busyLabel?: ReactNode;
  disabled?: boolean;
  onClick?: () => void;
  children: ReactNode;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      disabled={disabled || busy}
      aria-busy={busy || undefined}
      className={cn(
        'inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-sm border-0 px-3 py-[5px] text-[11px] leading-none font-medium whitespace-nowrap transition-[background-color,color] duration-150 ease-[ease] outline-none focus-visible:shadow-focus disabled:pointer-events-none disabled:opacity-55 max-lg:min-h-11 max-lg:min-w-11 max-lg:whitespace-normal',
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

/**
 * A notes cell: two lines, then "Show more" / "Show less" when the text runs longer (x-ui.truncated-notes,
 * .mh-notes-preview). An empty value is a quiet dash.
 */
export function RecordNotes({ text }: { text: string | null }) {
  const { t } = useT();
  const ref = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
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
  }, [open, text]);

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

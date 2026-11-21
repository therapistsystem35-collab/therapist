import { Fragment, type DragEvent, type HTMLAttributes, type KeyboardEvent, type MouseEvent, type ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/cn';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';
import { Checkbox } from './Checkbox';
import { ErrorState } from './ErrorState';
import { List } from './List';
import { TableOverlay } from './loading/TableOverlay';
import { Pagination } from './Pagination';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * List table. Props: columns, rows, loading, refetching, error, onRetry, empty, onRowClick, pagination,
 * rowKey, rowProps, emphasized, mobile, selection.
 * `emphasized` rows get `data-emphasized` and a primary tint; `data-state="selected"` is for checkbox selection only.
 * The header row sits on a faint muted band. Only rows with `onRowClick` (marked `data-clickable`) tint on hover;
 * other rows stay still, so a hover never suggests a click that does nothing.
 * A column reads `row[key]` unless it supplies `render`.
 * `loading` is the first load (skeleton while there are no rows); `refetching` dims the rows already shown
 * while a filter, search or page change loads. `mobile` renders each row as a ListRow below `md` instead of the table.
 */
export interface DataTableColumn<Row> {
  key: string;
  header: ReactNode;
  render?: (row: Row) => ReactNode;
  align?: 'start' | 'end';
  hideBelow?: 'lg' | 'xl';
  /** `muted` draws the cell text in the muted colour with tabular figures (a row number, a secondary value). Default `default`. */
  tone?: 'default' | 'muted';
  /** Let long text wrap (and break inside long words or URLs) instead of staying on one line, with a minimum width. Default off. */
  wrap?: boolean;
  /** A number or money column: end-aligned with tabular figures so digits line up. Default off. */
  numeric?: boolean;
}

/** Page numbers (the default mode). */
export interface DataTablePagePagination {
  mode?: 'page';
  page: number;
  lastPage: number;
  /** With `perPage`, adds the "showing x–y of z" summary; without them the pager shows only the page number. */
  total?: number;
  perPage?: number;
  onPage: (page: number) => void;
  /**
   * Always draw the "Showing 1–2 of 2 cases" summary, centred over the page buttons, even on a single page (the
   * record pages' footer). Needs `total` and `perPage`. Default off (unchanged: no summary).
   */
  summary?: boolean;
  /** What the summary counts ("cases"), already translated. Default "records". */
  label?: string;
}

/** Previous / next over a cursor, with the "showing x–y of z" summary. */
export interface DataTableCursorPagination {
  mode: 'cursor';
  currentPage: number;
  perPage: number;
  /** Leave out when the server sends no total; the pager then shows only the page number. */
  total?: number;
  hasMore: boolean;
  hasPrev: boolean;
  onNext: () => void;
  onPrev: () => void;
  label?: string;
  /** The physio panel's footer look (see Pagination `look`) with its visible Prev / Next text. */
  look?: 'default' | 'filament';
  prevLabel?: string;
  nextLabel?: string;
}

export type DataTablePagination = DataTablePagePagination | DataTableCursorPagination;

export type DataTableKey = string | number;

/** Row checkboxes. Needs `rowKey`; `rowLabel` names each checkbox for screen readers. */
export interface DataTableSelection<Row> {
  selected: DataTableKey[];
  onChange: (keys: DataTableKey[]) => void;
  rowLabel: (row: Row) => string;
}

/** Drag / a11y handlers only — no className or style. */
export type DataTableRowProps = Omit<
  Pick<
    HTMLAttributes<HTMLTableRowElement>,
    'draggable' | 'onDragStart' | 'onDragOver' | 'onDrop' | 'aria-label' | 'role'
  >,
  never
>;

export interface DataTableProps<Row> {
  columns: DataTableColumn<Row>[];
  rows: Row[];
  loading?: boolean;
  refetching?: boolean;
  error?: boolean;
  onRetry?: () => void;
  empty?: ReactNode;
  onRowClick?: (row: Row) => void;
  pagination?: DataTablePagination;
  rowKey?: (row: Row, index: number) => DataTableKey;
  rowProps?: (row: Row) => DataTableRowProps | undefined;
  emphasized?: (row: Row) => boolean;
  mobile?: (row: Row) => ReactNode;
  selection?: DataTableSelection<Row>;
  /**
   * `muted` draws the column headers small, medium weight and muted. `caps` is the record pages' header (Filament
   * .cl-table th): 11px uppercase semibold, faint, on a light band. Default `default` (unchanged).
   */
  headerTone?: 'default' | 'muted' | 'caps';
  /** `relaxed` is the record pages' body cells (Filament .cl-table td): 13px with 14px / 12px padding. Default `default`. */
  density?: 'default' | 'relaxed';
  /**
   * `flush` drops the table's own border and radius so it sits edge to edge in a card (SectionCard toolbar mode), and
   * puts the pager in a ruled footer; the phone list (`mobile`) loses its own border too. Default `framed` (unchanged).
   */
  frame?: 'framed' | 'flush';
  /** The width below which `mobile` replaces the table: `md` (768px, default) or `lg` (1024px, the income statement's labelled cards). */
  mobileBelow?: 'md' | 'lg';
}

function cellValue<Row>(column: DataTableColumn<Row>, row: Row): ReactNode {
  if (column.render !== undefined) {
    return column.render(row);
  }

  if (typeof row === 'object' && row !== null && column.key in row) {
    const value = (row as Record<string, unknown>)[column.key];
    if (value === null || value === undefined) {
      return '';
    }
    if (typeof value === 'string' || typeof value === 'number') {
      return value;
    }
    return value as ReactNode;
  }

  return null;
}

function interactiveTarget(target: EventTarget | null): boolean {
  return target instanceof Element && target.closest('a, button, input, select, textarea, label') !== null;
}

function hideBelowClass(hideBelow: 'lg' | 'xl' | undefined): string | undefined {
  if (hideBelow === 'lg') {
    return 'hidden lg:table-cell';
  }
  if (hideBelow === 'xl') {
    return 'hidden xl:table-cell';
  }
  return undefined;
}

function columnClass<Row>(column: DataTableColumn<Row>): string {
  return cn(
    column.align === 'end' || column.numeric === true ? 'text-end' : 'text-start',
    column.numeric === true && 'tabular-nums',
    hideBelowClass(column.hideBelow),
  );
}

const HEADER_TONE = {
  default: undefined,
  muted: 'text-xs font-medium text-muted-foreground',
  caps: 'h-auto px-3 py-2.5 text-[11px] font-semibold tracking-[0.05em] text-faint-foreground uppercase',
} as const;

const HEADER_BAND = { default: 'bg-muted/40', muted: 'bg-muted/40', caps: 'bg-band' } as const;

const HEADER_ROW = { default: 'hover:bg-transparent', muted: 'hover:bg-transparent', caps: 'border-muted hover:bg-transparent dark:border-border' } as const;

const CELL_DENSITY = { default: undefined, relaxed: 'px-3 py-3.5 text-[13px] whitespace-normal' } as const;

const ROW_DENSITY = { default: undefined, relaxed: 'border-band dark:border-border' } as const;

const CELL_TONE = { default: undefined, muted: 'text-muted-foreground tabular-nums' } as const;

/**
 * ui/table's TableRow tints every row on hover. Only a clickable row keeps that tint (plus a focus tint);
 * a still row hovers to its own resting background (transparent, the emphasized tint, or the selected fill).
 */
function rowClass(clickable: boolean, emphasized: boolean, selected: boolean): string {
  if (clickable) {
    return cn('cursor-pointer outline-none focus-visible:bg-muted', emphasized && 'bg-primary/5 hover:bg-primary/10');
  }
  if (selected) {
    return 'hover:bg-muted';
  }
  return emphasized ? 'bg-primary/5 hover:bg-primary/5' : 'hover:bg-transparent';
}

function Pager({ pagination, busy }: { pagination: DataTablePagination; busy: boolean }) {
  if (pagination.mode === 'cursor') {
    return (
      <Pagination
        variant="footer"
        total={pagination.total}
        perPage={pagination.perPage}
        currentPage={pagination.currentPage}
        hasMore={pagination.hasMore}
        hasPrev={pagination.hasPrev}
        onNext={pagination.onNext}
        onPrev={pagination.onPrev}
        label={pagination.label}
        look={pagination.look}
        prevLabel={pagination.prevLabel}
        nextLabel={pagination.nextLabel}
        busy={busy}
      />
    );
  }

  if (pagination.summary === true) {
    return (
      <Pagination
        page={pagination.page}
        lastPage={pagination.lastPage}
        total={pagination.total}
        perPage={pagination.perPage}
        onPage={pagination.onPage}
        label={pagination.label}
        showSummary
        align="center"
        busy={busy}
      />
    );
  }

  return <Pagination page={pagination.page} lastPage={pagination.lastPage} total={pagination.total} perPage={pagination.perPage} onPage={pagination.onPage} busy={busy} />;
}

export function DataTable<Row>({
  columns,
  rows,
  loading = false,
  refetching = false,
  error = false,
  onRetry,
  empty,
  onRowClick,
  pagination,
  rowKey,
  rowProps,
  emphasized,
  mobile,
  selection,
  headerTone = 'default',
  density = 'default',
  frame = 'framed',
  mobileBelow = 'md',
}: DataTableProps<Row>) {
  const { t } = useT();
  const belowMd = useIsMobile();
  const belowLg = useMediaQuery('(max-width: 1023px)');
  const isMobile = mobileBelow === 'lg' ? belowLg || belowMd : belowMd;
  const showError = error && rows.length === 0;
  const showSkeleton = !showError && loading && rows.length === 0;
  const showTable = showSkeleton || rows.length > 0;
  const showList = mobile !== undefined && isMobile && rows.length > 0;
  const keyOf = (row: Row, index: number): DataTableKey => (rowKey ? rowKey(row, index) : index);
  const selectable = selection !== undefined && rowKey !== undefined;
  const selected = new Set(selection?.selected ?? []);
  const allKeys = rows.map(keyOf);
  const allSelected = selectable && allKeys.length > 0 && allKeys.every((key) => selected.has(key));
  const baseColumns = columns.length > 0 ? columns : [{ key: 'loading', header: null } as DataTableColumn<Row>];
  const skeletonColumns = selectable ? [{ key: '__select', header: null } as DataTableColumn<Row>, ...baseColumns] : baseColumns;

  const toggleRow = (key: DataTableKey, checked: boolean) => {
    const others = (selection?.selected ?? []).filter((item) => item !== key);
    selection?.onChange(checked ? [...others, key] : others);
  };

  const toggleAll = (checked: boolean) => {
    selection?.onChange(checked ? allKeys : []);
  };

  const onClick = (row: Row) => (event: MouseEvent<HTMLTableRowElement>) => {
    // React bubbles clicks from portals (a row's action menu, a dialog it opens) up to the row; only clicks inside the row count.
    if (onRowClick === undefined || interactiveTarget(event.target) || !(event.target instanceof Node && event.currentTarget.contains(event.target))) {
      return;
    }
    onRowClick(row);
  };

  const onKeyDown = (row: Row) => (event: KeyboardEvent<HTMLTableRowElement>) => {
    // Only the focused row itself, not a control inside it or a menu it portals out.
    if (onRowClick === undefined || event.target !== event.currentTarget || (event.key !== 'Enter' && event.key !== ' ')) {
      return;
    }
    event.preventDefault();
    onRowClick(row);
  };

  const body = showError ? (
    <ErrorState size="compact" onRetry={onRetry} retrying={loading || refetching} />
  ) : showList ? (
    <List frame={frame === 'flush' ? 'flush' : 'card'}>
      {rows.map((row, index) => (
        <Fragment key={keyOf(row, index)}>{mobile(row)}</Fragment>
      ))}
    </List>
  ) : showTable ? (
    <Table>
      <TableHeader data-header-tone={headerTone} className={HEADER_BAND[headerTone]}>
        <TableRow className={HEADER_ROW[headerTone]}>
          {selectable ? (
            <TableHead scope="col" className="w-10">
              <Checkbox checked={allSelected} onCheckedChange={toggleAll} aria-label={t('kit.data_table.select_all')} />
            </TableHead>
          ) : null}
          {columns.map((column) => (
            <TableHead key={column.key} scope="col" className={cn(columnClass(column), HEADER_TONE[headerTone])}>
              {column.header}
            </TableHead>
          ))}
        </TableRow>
      </TableHeader>
      <TableBody>
        {showSkeleton
          ? Array.from({ length: 4 }, (_, rowIndex) => (
              <TableRow key={rowIndex} className="hover:bg-transparent">
                {skeletonColumns.map((column) => (
                  <TableCell key={column.key} className={hideBelowClass(column.hideBelow)}>
                    <Skeleton className="h-4 w-full" />
                  </TableCell>
                ))}
              </TableRow>
            ))
          : rows.map((row, index) => {
              const extra = rowProps?.(row);
              const key = keyOf(row, index);
              const isEmphasized = emphasized?.(row) === true;
              const isSelected = selectable && selected.has(key);

              return (
                <TableRow
                  key={key}
                  className={cn(rowClass(onRowClick !== undefined, isEmphasized, isSelected), ROW_DENSITY[density])}
                  data-state={isSelected ? 'selected' : undefined}
                  data-emphasized={isEmphasized ? '' : undefined}
                  data-clickable={onRowClick ? '' : undefined}
                  onClick={onRowClick ? onClick(row) : undefined}
                  onKeyDown={onRowClick ? onKeyDown(row) : undefined}
                  tabIndex={onRowClick ? 0 : undefined}
                  role={extra?.role ?? (onRowClick ? 'link' : undefined)}
                  aria-label={extra?.['aria-label']}
                  draggable={extra?.draggable}
                  onDragStart={extra?.onDragStart as ((event: DragEvent<HTMLTableRowElement>) => void) | undefined}
                  onDragOver={extra?.onDragOver as ((event: DragEvent<HTMLTableRowElement>) => void) | undefined}
                  onDrop={extra?.onDrop as ((event: DragEvent<HTMLTableRowElement>) => void) | undefined}
                >
                  {selectable ? (
                    <TableCell className="w-10">
                      <Checkbox
                        checked={selected.has(key)}
                        onCheckedChange={(checked) => toggleRow(key, checked)}
                        aria-label={t('kit.data_table.select_row', { name: selection?.rowLabel(row) ?? '' })}
                      />
                    </TableCell>
                  ) : null}
                  {columns.map((column) => (
                    <TableCell key={column.key} data-tone={column.tone === 'muted' ? 'muted' : undefined} className={cn(columnClass(column), CELL_TONE[column.tone ?? 'default'], CELL_DENSITY[density], column.wrap === true && 'min-w-48 whitespace-normal [overflow-wrap:anywhere]')}>
                      {cellValue(column, row)}
                    </TableCell>
                  ))}
                </TableRow>
              );
            })}
      </TableBody>
    </Table>
  ) : (
    <div className="px-4 py-6">{empty ?? <p className="text-center text-sm text-muted-foreground">{t('kit.nothing_to_show')}</p>}</div>
  );

  if (frame === 'flush') {
    return (
      <div className="grid" aria-busy={loading || refetching ? true : undefined}>
        <div className="relative min-w-0">
          {body}
          <TableOverlay show={refetching && rows.length > 0} />
        </div>
        {pagination !== undefined ? (
          <div data-slot="data-table-footer" className="border-t border-muted bg-card px-6 py-4 max-sm:p-4 dark:border-border">
            <Pager pagination={pagination} busy={refetching} />
          </div>
        ) : null}
      </div>
    );
  }

  return (
    <div className="grid gap-3" aria-busy={loading || refetching ? true : undefined}>
      <div className={cn('relative', showList ? undefined : 'overflow-hidden rounded-md border')}>
        {body}
        <TableOverlay show={refetching && rows.length > 0} />
      </div>
      {pagination !== undefined ? <Pager pagination={pagination} busy={refetching} /> : null}
    </div>
  );
}

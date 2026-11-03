import type { DragEvent, HTMLAttributes, KeyboardEvent, MouseEvent, ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/cn';
import { Pagination } from './Pagination';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * List table. Props: columns, rows, loading, empty, onRowClick, pagination,
 * rowKey, rowProps, emphasized.
 * A column reads `row[key]` unless it supplies `render`.
 */
export interface DataTableColumn<Row> {
  key: string;
  header: ReactNode;
  render?: (row: Row) => ReactNode;
  align?: 'start' | 'end';
  hideBelow?: 'lg' | 'xl';
}

export interface DataTablePagination {
  page: number;
  lastPage: number;
  onPage: (page: number) => void;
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
  empty?: ReactNode;
  onRowClick?: (row: Row) => void;
  pagination?: DataTablePagination;
  rowKey?: (row: Row, index: number) => string | number;
  rowProps?: (row: Row) => DataTableRowProps | undefined;
  emphasized?: (row: Row) => boolean;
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
  return cn(column.align === 'end' ? 'text-end' : 'text-start', hideBelowClass(column.hideBelow));
}

export function DataTable<Row>({
  columns,
  rows,
  loading = false,
  empty,
  onRowClick,
  pagination,
  rowKey,
  rowProps,
  emphasized,
}: DataTableProps<Row>) {
  const { t } = useT();
  const showSkeleton = loading && rows.length === 0;
  const showTable = showSkeleton || rows.length > 0;
  const skeletonColumns = columns.length > 0 ? columns : [{ key: 'loading', header: null } as DataTableColumn<Row>];

  const onClick = (row: Row) => (event: MouseEvent<HTMLTableRowElement>) => {
    if (onRowClick === undefined || interactiveTarget(event.target)) {
      return;
    }
    onRowClick(row);
  };

  const onKeyDown = (row: Row) => (event: KeyboardEvent<HTMLTableRowElement>) => {
    if (onRowClick === undefined || (event.key !== 'Enter' && event.key !== ' ')) {
      return;
    }
    event.preventDefault();
    onRowClick(row);
  };

  return (
    <div className="grid gap-3" aria-busy={loading ? true : undefined}>
      <div className="overflow-hidden rounded-md border">
        {showTable ? (
          <Table>
            <TableHeader>
              <TableRow>
                {columns.map((column) => (
                  <TableHead key={column.key} scope="col" className={columnClass(column)}>
                    {column.header}
                  </TableHead>
                ))}
              </TableRow>
            </TableHeader>
            <TableBody>
              {showSkeleton
                ? Array.from({ length: 4 }, (_, rowIndex) => (
                    <TableRow key={rowIndex}>
                      {skeletonColumns.map((column) => (
                        <TableCell key={column.key} className={hideBelowClass(column.hideBelow)}>
                          <Skeleton className="h-4 w-full" />
                        </TableCell>
                      ))}
                    </TableRow>
                  ))
                : rows.map((row, index) => {
                    const extra = rowProps?.(row);

                    return (
                      <TableRow
                        key={rowKey ? rowKey(row, index) : index}
                        className={onRowClick ? 'cursor-pointer outline-none focus-visible:bg-muted' : undefined}
                        data-state={emphasized?.(row) === true ? 'selected' : undefined}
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
                        {columns.map((column) => (
                          <TableCell key={column.key} className={columnClass(column)}>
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
        )}
      </div>
      {pagination !== undefined ? <Pagination page={pagination.page} lastPage={pagination.lastPage} onPage={pagination.onPage} /> : null}
    </div>
  );
}

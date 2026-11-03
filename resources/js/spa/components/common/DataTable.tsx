import type { DragEvent, HTMLAttributes, KeyboardEvent, MouseEvent, ReactNode } from 'react';
import { Pagination } from './Pagination';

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

function hideBelowClass(hideBelow: 'lg' | 'xl' | undefined): string {
  if (hideBelow === 'lg') {
    return 'hidden lg:table-cell';
  }
  if (hideBelow === 'xl') {
    return 'hidden xl:table-cell';
  }
  return '';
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
  const alignClass = (align: 'start' | 'end' | undefined) => (align === 'end' ? 'text-end' : 'text-start');
  const showSkeleton = loading && rows.length === 0;
  const showTable = showSkeleton || rows.length > 0;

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
      <div className="overflow-hidden rounded-card border border-border bg-surface">
        {showTable ? (
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-start text-sm">
              <thead>
                <tr className="border-b border-border">
                  {columns.map((column) => (
                    <th
                      key={column.key}
                      scope="col"
                      className={`px-4 py-3 text-label font-medium text-muted-foreground ${alignClass(column.align)} ${hideBelowClass(column.hideBelow)}`.trim()}
                    >
                      {column.header}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {showSkeleton
                  ? Array.from({ length: 4 }, (_, rowIndex) => (
                      <tr key={rowIndex} className="border-b border-border last:border-b-0">
                        {(columns.length > 0 ? columns : [{ key: 'loading' } as DataTableColumn<Row>]).map((column) => (
                          <td key={column.key} className={`px-4 py-3 ${hideBelowClass(column.hideBelow)}`.trim()}>
                            <span className="block h-3 animate-pulse rounded bg-border" />
                          </td>
                        ))}
                      </tr>
                    ))
                  : rows.map((row, index) => {
                      const extra = rowProps?.(row);
                      const isEmphasized = emphasized?.(row) === true;
                      const baseClass = onRowClick
                        ? 'cursor-pointer border-b border-border last:border-b-0 hover:bg-primary/5 focus-visible:bg-primary/10'
                        : 'border-b border-border last:border-b-0';
                      const emphasizeClass = isEmphasized ? 'border-s-2 border-s-primary bg-primary/5' : '';

                      return (
                        <tr
                          key={rowKey ? rowKey(row, index) : index}
                          className={`${baseClass} ${emphasizeClass}`.trim()}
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
                            <td
                              key={column.key}
                              className={`px-4 py-3 align-middle ${alignClass(column.align)} ${hideBelowClass(column.hideBelow)}`.trim()}
                            >
                              {cellValue(column, row)}
                            </td>
                          ))}
                        </tr>
                      );
                    })}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="px-4 py-6">{empty ?? <p className="text-center text-sm text-muted-foreground">Nothing to show.</p>}</div>
        )}
      </div>
      {pagination !== undefined ? <Pagination page={pagination.page} lastPage={pagination.lastPage} onPage={pagination.onPage} /> : null}
    </div>
  );
}

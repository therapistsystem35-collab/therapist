import type { KeyboardEvent, MouseEvent, ReactNode } from 'react';
import { Pagination } from './Pagination';

/**
 * List table. Props: columns, rows, loading, empty, onRowClick, pagination.
 * A column reads `row[key]` unless it supplies `render`.
 */
export interface DataTableColumn<Row> {
  key: string;
  header: ReactNode;
  render?: (row: Row) => ReactNode;
  align?: 'start' | 'end';
}

export interface DataTablePagination {
  page: number;
  lastPage: number;
  onPage: (page: number) => void;
}

export interface DataTableProps<Row> {
  columns: DataTableColumn<Row>[];
  rows: Row[];
  loading?: boolean;
  empty?: ReactNode;
  onRowClick?: (row: Row) => void;
  pagination?: DataTablePagination;
  rowKey?: (row: Row, index: number) => string | number;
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

export function DataTable<Row>({
  columns,
  rows,
  loading = false,
  empty,
  onRowClick,
  pagination,
  rowKey,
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
                    <th key={column.key} scope="col" className={`px-4 py-3 text-label font-medium text-muted ${alignClass(column.align)}`}>
                      {column.header}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {showSkeleton
                  ? Array.from({ length: 4 }, (_, rowIndex) => (
                      <tr key={rowIndex} className="border-b border-border last:border-b-0">
                        {(columns.length > 0 ? columns : [{ key: 'loading' }]).map((column) => (
                          <td key={column.key} className="px-4 py-3">
                            <span className="block h-3 animate-pulse rounded bg-border" />
                          </td>
                        ))}
                      </tr>
                    ))
                  : rows.map((row, index) => (
                      <tr
                        key={rowKey ? rowKey(row, index) : index}
                        className={
                          onRowClick
                            ? 'cursor-pointer border-b border-border last:border-b-0 hover:bg-primary/5 focus-visible:bg-primary/10'
                            : 'border-b border-border last:border-b-0'
                        }
                        onClick={onRowClick ? onClick(row) : undefined}
                        onKeyDown={onRowClick ? onKeyDown(row) : undefined}
                        tabIndex={onRowClick ? 0 : undefined}
                      >
                        {columns.map((column) => (
                          <td key={column.key} className={`px-4 py-3 align-middle ${alignClass(column.align)}`}>
                            {cellValue(column, row)}
                          </td>
                        ))}
                      </tr>
                    ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="px-4 py-6">{empty ?? <p className="text-center text-sm text-muted">Nothing to show.</p>}</div>
        )}
      </div>
      {pagination !== undefined ? <Pagination page={pagination.page} lastPage={pagination.lastPage} onPage={pagination.onPage} /> : null}
    </div>
  );
}

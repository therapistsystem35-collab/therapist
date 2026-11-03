import type { ReactNode } from 'react';

export interface TableColumn {
  key: string;
  header: ReactNode;
}

/**
 * Data table. The page passes columns, rows, and the empty state.
 * Cell markup stays inside the component.
 */
export function Table({
  columns,
  rows,
  empty,
}: {
  columns: TableColumn[];
  rows: Record<string, ReactNode>[];
  empty?: ReactNode;
}) {
  return (
    <div className="overflow-x-auto rounded-card border border-border bg-surface shadow-card">
      <table className="w-full border-collapse text-left text-control">
        <thead>
          <tr>
            {columns.map((column) => (
              <th key={column.key} className="border-b border-border px-3 py-2 text-label font-medium text-muted-foreground">
                {column.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.length === 0 ? (
            <tr>
              <td className="px-3 py-4 text-muted-foreground" colSpan={columns.length}>
                {empty}
              </td>
            </tr>
          ) : (
            rows.map((row, index) => (
              <tr key={index}>
                {columns.map((column) => (
                  <td key={column.key} className="border-b border-border px-3 py-2 text-foreground">
                    {row[column.key]}
                  </td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  );
}

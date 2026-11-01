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
    <div className="pcd-card pcd-card--table">
      <table className="pcd-table">
        <thead>
          <tr className="pcd-table__row">
            {columns.map((column) => (
              <th key={column.key} className="pcd-table__th">{column.header}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.length === 0 ? (
            <tr className="pcd-table__row">
              <td className="pcd-table__td" colSpan={columns.length}>{empty}</td>
            </tr>
          ) : (
            rows.map((row, index) => (
              <tr key={index} className="pcd-table__row">
                {columns.map((column) => (
                  <td key={column.key} className="pcd-table__td">{row[column.key]}</td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  );
}

import type { ReactNode } from 'react';

export interface PrintColumn {
  key: string;
  header: ReactNode;
  align?: 'start' | 'end';
  /** Cell holds database free text: laid out by its own direction. */
  auto?: boolean;
}

/** Report table (base-styles `table` / `th` / `td`): hairline rows, muted header, no zebra. */
export function PrintTable({ columns, rows, empty }: { columns: PrintColumn[]; rows: Record<string, ReactNode>[]; empty?: ReactNode }) {
  if (rows.length === 0) {
    return empty !== undefined ? <p className="mt-1 text-print-table italic text-muted-foreground">{empty}</p> : null;
  }

  return (
    <table className="mt-1 w-full border-collapse text-print-table">
      <thead>
        <tr>
          {columns.map((column) => (
            <th
              key={column.key}
              scope="col"
              className={`border-b border-border px-1.5 py-1 text-print-label font-semibold text-muted-foreground ${column.align === 'end' ? 'text-end' : 'text-start'}`}
            >
              {column.header}
            </th>
          ))}
        </tr>
      </thead>
      <tbody>
        {rows.map((row, index) => (
          <tr key={index} className="break-inside-avoid">
            {columns.map((column) => (
              <td key={column.key} dir={column.auto === true ? 'auto' : undefined} className={`border-b border-muted p-1.5 align-top ${column.align === 'end' ? 'text-end' : 'text-start'}`}>
                {row[column.key]}
              </td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

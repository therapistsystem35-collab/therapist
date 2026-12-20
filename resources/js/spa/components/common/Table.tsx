import type { ReactNode } from 'react';
import { Table as TablePrimitive, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
    <div className="overflow-hidden rounded-md border">
      <TablePrimitive>
        <TableHeader>
          <TableRow>
            {columns.map((column) => (
              <TableHead key={column.key} className="text-start">
                {column.header}
              </TableHead>
            ))}
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.length === 0 ? (
            <TableRow>
              <TableCell className="text-muted-foreground" colSpan={columns.length}>
                {empty}
              </TableCell>
            </TableRow>
          ) : (
            rows.map((row, index) => (
              <TableRow key={index}>
                {columns.map((column) => (
                  <TableCell key={column.key}>{row[column.key]}</TableCell>
                ))}
              </TableRow>
            ))
          )}
        </TableBody>
      </TablePrimitive>
    </div>
  );
}

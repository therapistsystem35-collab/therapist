import type { ReactNode } from 'react';
import { Table as TablePrimitive, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { CheckIcon, XIcon } from './icons';
import { useT } from '@/lib/i18n/I18nProvider';

export interface ComparisonColumn {
  key: string;
  header: ReactNode;
  /** The recommended column is tinted. */
  highlight?: boolean;
}

export interface ComparisonRow {
  key: string;
  label: ReactNode;
  /** Per column: `true` / `false` draw a check or a cross (with a screen-reader word); anything else is shown as is. */
  values: Record<string, boolean | ReactNode>;
}

/** Feature-by-plan grid (plans side by side). Props: caption, columns, rows. */
export function ComparisonTable({ caption, columns, rows }: { caption: ReactNode; columns: ComparisonColumn[]; rows: ComparisonRow[] }) {
  const { t } = useT();

  const cell = (value: boolean | ReactNode) => {
    if (value === true) {
      return (
        <>
          <CheckIcon className="mx-auto size-4 text-success" aria-hidden="true" />
          <span className="sr-only">{t('kit.included')}</span>
        </>
      );
    }
    if (value === false) {
      return (
        <>
          <XIcon className="mx-auto size-4 text-muted-foreground" aria-hidden="true" />
          <span className="sr-only">{t('kit.excluded')}</span>
        </>
      );
    }

    return value;
  };

  return (
    <div className="overflow-x-auto rounded-lg border border-border bg-card">
      <TablePrimitive>
        <caption className="sr-only">{caption}</caption>
        <TableHeader>
          <TableRow>
            <TableHead className="text-start" />
            {columns.map((column) => (
              <TableHead key={column.key} scope="col" className={column.highlight ? 'bg-primary/8 text-center text-foreground' : 'text-center'}>
                {column.header}
              </TableHead>
            ))}
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.map((row) => (
            <TableRow key={row.key}>
              <TableHead scope="row" className="text-start font-medium text-foreground">
                {row.label}
              </TableHead>
              {columns.map((column) => (
                <TableCell key={column.key} className={column.highlight ? 'bg-primary/8 text-center' : 'text-center'}>
                  {cell(row.values[column.key])}
                </TableCell>
              ))}
            </TableRow>
          ))}
        </TableBody>
      </TablePrimitive>
    </div>
  );
}

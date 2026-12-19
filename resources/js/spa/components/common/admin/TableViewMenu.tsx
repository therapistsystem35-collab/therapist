import type { ReactNode } from 'react';

/**
 * The body of an admin table's "Table view" popover: roomy rows, the optional columns, and the reset button
 * (passed in as `reset`). Raw checkboxes on purpose: a compact list that matches the popover's density.
 */
export function TableViewMenu({
  roomyLabel,
  comfortable,
  onComfortable,
  columnsLabel,
  columns,
  isShown,
  onToggle,
  reset,
}: {
  roomyLabel: string;
  comfortable: boolean;
  onComfortable: (comfortable: boolean) => void;
  columnsLabel: string;
  columns: { key: string; header: ReactNode }[];
  isShown: (key: string) => boolean;
  onToggle: (key: string, shown: boolean) => void;
  reset: ReactNode;
}) {
  return (
    <div className="grid max-h-[60svh] gap-2 overflow-y-auto p-1">
      <label className="flex min-h-9 cursor-pointer items-center gap-2 font-medium">
        <input className="size-4 accent-primary" type="checkbox" checked={comfortable} onChange={(event) => onComfortable(event.target.checked)} />
        {roomyLabel}
      </label>
      {columns.length > 0 && (
        <fieldset className="border-t pt-2">
          <legend className="text-xs font-semibold text-muted-foreground">{columnsLabel}</legend>
          {columns.map((column) => (
            <label key={column.key} className="flex min-h-9 cursor-pointer items-center gap-2">
              <input type="checkbox" className="size-4 accent-primary" checked={isShown(column.key)} onChange={(event) => onToggle(column.key, event.target.checked)} />
              {column.header}
            </label>
          ))}
        </fieldset>
      )}
      {reset}
    </div>
  );
}

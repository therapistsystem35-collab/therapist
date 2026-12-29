import { Checkbox } from '@/components/common/Checkbox';
import type { ReactNode } from 'react';

/**
 * The body of an admin table's "Table view" popover: roomy rows, the optional columns, and the reset button
 * (passed in as `reset`). The kit Checkbox, like every other admin checkbox.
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
      <div className="flex min-h-9 items-center">
        <Checkbox label={roomyLabel} checked={comfortable} onCheckedChange={onComfortable} />
      </div>
      {columns.length > 0 && (
        <fieldset className="border-t pt-2">
          <legend className="text-xs font-semibold text-muted-foreground">{columnsLabel}</legend>
          {columns.map((column) => (
            <div key={column.key} className="flex min-h-9 items-center">
              <Checkbox label={column.header} checked={isShown(column.key)} onCheckedChange={(checked) => onToggle(column.key, checked)} />
            </div>
          ))}
        </fieldset>
      )}
      {reset}
    </div>
  );
}

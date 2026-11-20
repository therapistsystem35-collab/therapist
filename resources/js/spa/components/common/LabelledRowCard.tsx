import type { ReactNode } from 'react';

export interface LabelledRowField {
  label: ReactNode;
  value: ReactNode;
}

/**
 * A table row as a phone card, for DataTable's `mobile` slot when every cell keeps its column name (the income statement's
 * transactions): one line per field with the label in small caps at the start and the value at the end, then the actions.
 * It is a list item: DataTable puts it in its list.
 */
export function LabelledRowCard({ fields, actions }: { fields: LabelledRowField[]; actions?: ReactNode }) {
  return (
    <div role="listitem" data-slot="labelled-row-card" className="grid gap-2 border-b border-border p-4 last:border-b-0">
      {fields.map((field, index) => (
        <div key={index} className="flex min-w-0 items-baseline justify-between gap-3 text-[13px]">
          <span className="shrink-0 text-[11px] font-semibold tracking-[0.05em] text-faint-foreground uppercase">{field.label}</span>
          <span className="min-w-0 text-end text-foreground [overflow-wrap:anywhere]">{field.value}</span>
        </div>
      ))}
      {actions !== undefined ? <div className="flex justify-end pt-1">{actions}</div> : null}
    </div>
  );
}

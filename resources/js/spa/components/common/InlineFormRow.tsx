import type { ReactNode } from 'react';

/**
 * A form laid out as one horizontal row of cells, with the submit control as the last cell (the income statement's
 * Quick Entry). From 1200px the five fields take 1 / 1.2 / 2 / 1 / 1.2 parts and the action sits at the end; below that
 * the cells wrap into three columns (the action ends the second row). Fields align to the bottom, so the action lines up
 * with the controls. Pass the fields as children, in order.
 */
export function InlineFormRow({ children, action }: { children: ReactNode; action: ReactNode }) {
  return (
    <div
      data-slot="inline-form-row"
      className="grid grid-cols-3 items-end gap-3 min-[1200px]:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.2fr)_auto]"
    >
      {children}
      <div className="flex min-w-0 flex-col justify-end max-[1199px]:[&>*]:w-full">{action}</div>
    </div>
  );
}

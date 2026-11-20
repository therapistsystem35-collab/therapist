import type { ReactNode } from 'react';

/** A control with its save button right after it. Below 560px the button drops under the control, full width. */
export function InlineSaveRow({ control, action }: { control: ReactNode; action: ReactNode }) {
  return (
    <div className="flex items-stretch gap-2.5 max-[560px]:flex-col max-[560px]:[&_button]:w-full">
      <div className="min-w-0 flex-1">{control}</div>
      <div className="flex shrink-0 items-stretch">{action}</div>
    </div>
  );
}

import type { ReactNode } from 'react';

/** A control with its save button right after it (`short`: the control stops at 22rem, a number field). Below 560px the button drops under the control, full width. */
export function InlineSaveRow({ control, action, short = false }: { control: ReactNode; action: ReactNode; short?: boolean }) {
  return (
    <div className="flex items-stretch gap-2.5 max-[560px]:flex-col max-[560px]:[&_button]:w-full">
      <div className={short ? 'min-w-0 flex-[0_1_22rem] max-[560px]:flex-auto' : 'min-w-0 flex-1'}>{control}</div>
      <div className="flex shrink-0 items-stretch">{action}</div>
    </div>
  );
}

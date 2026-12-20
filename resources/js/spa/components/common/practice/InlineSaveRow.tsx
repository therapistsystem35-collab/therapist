import type { ReactNode } from 'react';

/** Keep both practice forms aligned, even when a field has an error below it. */
export function InlineSaveRow({ control, action }: { control: ReactNode; action: ReactNode }) {
  return (
    <div className="grid grid-cols-1 items-start gap-2.5 sm:grid-cols-[minmax(0,1fr)_9rem]">
      <div className="min-w-0">{control}</div>
      <div className="grid min-h-11 sm:min-h-10">{action}</div>
    </div>
  );
}

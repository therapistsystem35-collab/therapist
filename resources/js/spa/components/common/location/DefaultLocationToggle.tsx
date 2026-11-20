import type { ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';

/** The "Make this the default clinic location" card: a checkbox, its title and a line of help. */
export function DefaultLocationToggle({ id, checked, title, help, onCheckedChange }: { id: string; checked: boolean; title: ReactNode; help: ReactNode; onCheckedChange: (checked: boolean) => void }) {
  return (
    <div className="flex items-start gap-3.5 rounded-2xl border border-border bg-band px-4 py-3.5">
      <Checkbox id={id} checked={checked} onCheckedChange={onCheckedChange} />
      <label htmlFor={id} className="grid min-w-0 cursor-pointer gap-1">
        <strong className="text-sm font-semibold text-foreground">{title}</strong>
        <span className="text-small leading-[1.45] text-muted-foreground">{help}</span>
      </label>
    </div>
  );
}

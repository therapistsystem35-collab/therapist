import type { ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';

/** The "Make this the default clinic location" card: a checkbox, its title and a line of help. */
export function DefaultLocationToggle({ id, checked, title, help, onCheckedChange }: { id: string; checked: boolean; title: ReactNode; help: ReactNode; onCheckedChange: (checked: boolean) => void }) {
  return (
    <div className="flex items-start gap-[0.85rem] rounded-2xl border border-border bg-band px-[1.15rem] py-4">
      <Checkbox id={id} checked={checked} onCheckedChange={onCheckedChange} />
      <label htmlFor={id} className="grid min-w-0 cursor-pointer">
        <strong className="text-[0.88rem] font-semibold text-foreground">{title}</strong>
        <span className="mt-[0.35rem] text-[0.8125rem] leading-[1.45] text-muted-foreground">{help}</span>
      </label>
    </div>
  );
}

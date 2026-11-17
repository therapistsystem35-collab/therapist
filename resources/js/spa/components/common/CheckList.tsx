import { useId, type ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';

export interface CheckListItem {
  value: string;
  label: ReactNode;
  checked: boolean;
  disabled?: boolean;
}

export interface CheckListProps {
  items: CheckListItem[];
  onChange: (value: string, checked: boolean) => void;
}

/**
 * A short list of checkboxes in one bordered box (the Filament export modal's section list,
 * public/css/filament/form-modal.css). Each row toggles on its own.
 */
export function CheckList({ items, onChange }: CheckListProps) {
  const base = useId();

  return (
    <div className="flex flex-col gap-[0.55rem] rounded-[0.65rem] border border-border bg-card px-4 py-[0.9rem]">
      {items.map((item, index) => {
        const id = `${base}-${index}`;

        return (
          <label key={item.value} htmlFor={id} className="flex cursor-pointer items-center gap-[0.65rem] text-[0.84rem] text-foreground has-[:disabled]:cursor-not-allowed">
            <Checkbox id={id} value={item.value} checked={item.checked} disabled={item.disabled} onCheckedChange={(checked) => onChange(item.value, checked)} />
            {item.label}
          </label>
        );
      })}
    </div>
  );
}

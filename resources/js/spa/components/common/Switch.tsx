import type { ReactNode } from 'react';
import { Switch as SwitchPrimitive } from '@/components/ui/switch';

/** Switch. Space toggles; `onChange` gets the new state. */
export function Switch({
  checked,
  onChange,
  label,
  id,
  disabled = false,
}: {
  id?: string;
  checked: boolean;
  disabled?: boolean;
  label?: ReactNode;
  onChange: (checked: boolean) => void;
}) {
  return (
    <label className="inline-flex items-center gap-2 text-sm text-foreground" htmlFor={id}>
      <SwitchPrimitive id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
      {label !== undefined && <span>{label}</span>}
    </label>
  );
}

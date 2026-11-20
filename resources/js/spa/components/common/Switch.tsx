import type { ReactNode } from 'react';
import { Switch as SwitchPrimitive } from '@/components/ui/switch';

/** Switch. Space toggles; `onChange` gets the new state. */
export function Switch({
  checked,
  onChange,
  label,
  labelledBy,
  id,
  disabled = false,
  size = 'default',
}: {
  id?: string;
  /** The id of text elsewhere that names the switch, when it has no label of its own (a settings row). */
  labelledBy?: string;
  checked: boolean;
  disabled?: boolean;
  /** `sm` for a row of many switches (a day of the week). */
  size?: 'sm' | 'default';
  label?: ReactNode;
  onChange: (checked: boolean) => void;
}) {
  return (
    <label className="inline-flex items-center gap-2 text-sm text-foreground" htmlFor={id}>
      <SwitchPrimitive id={id} checked={checked} disabled={disabled} size={size} aria-labelledby={labelledBy} onCheckedChange={onChange} />
      {label !== undefined && <span>{label}</span>}
    </label>
  );
}

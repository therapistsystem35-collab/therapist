import type { ReactNode } from 'react';
import { Switch as SwitchPrimitive } from '@/components/ui/switch';

/** One row of the Page layout modal (Filament's layout settings row): the section's name and hint, and its On / Off switch. */
export function LayoutPrefRow({
  id,
  label,
  hint,
  checked,
  stateLabel,
  switchLabel,
  onChange,
}: {
  id: string;
  label: ReactNode;
  hint: ReactNode;
  checked: boolean;
  /** The "On" / "Off" word beside the switch. */
  stateLabel: string;
  /** The accessible name of the switch ("Show Treatment"). */
  switchLabel: string;
  onChange: (checked: boolean) => void;
}) {
  const labelId = `${id}-label`;

  return (
    <div className="flex items-center justify-between gap-4 border-b border-modal-divider py-3 last:border-b-0">
      <div className="min-w-0">
        <p id={labelId} className="m-0 text-sm font-semibold text-foreground">{label}</p>
        <p className="m-0 mt-0.5 text-xs text-faint-foreground">{hint}</p>
      </div>
      <label htmlFor={id} className="inline-flex shrink-0 items-center gap-2">
        <SwitchPrimitive id={id} checked={checked} aria-label={switchLabel} onCheckedChange={onChange} />
        <span aria-hidden="true" className="min-w-6 text-xs font-medium text-muted-foreground">{stateLabel}</span>
      </label>
    </div>
  );
}

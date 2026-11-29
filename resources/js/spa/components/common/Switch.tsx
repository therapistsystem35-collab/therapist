import type { ReactNode } from 'react';
import { Switch as SwitchPrimitive } from '@/components/ui/switch';

/**
 * `variant="settings"`: the Physio Settings page's switch (production's `.switch`): 44x24 with no border or shadow (not
 * even the focus ring), an 18px shadowed thumb 4px in from the start edge that moves 18px when on, in both directions.
 */
const SWITCH_VARIANT_CLASSES = {
  default: { root: undefined, thumb: undefined },
  settings: {
    root: 'border-0 shadow-none focus-visible:ring-0 data-[size=default]:h-6 data-[size=default]:w-11',
    thumb: 'ms-1 shadow-switch-thumb group-data-[size=default]/switch:size-4.5 data-[state=checked]:translate-x-4.5 rtl:data-[state=checked]:translate-x-4.5',
  },
} as const;

/** Switch. Space toggles; `onChange` gets the new state. */
export function Switch({
  checked,
  onChange,
  label,
  labelledBy,
  describedBy,
  ariaLabel,
  id,
  disabled = false,
  size = 'default',
  variant = 'default',
}: {
  id?: string;
  /** The id of text elsewhere that names the switch, when it has no label of its own (a settings row). */
  labelledBy?: string;
  /** The id of text that explains the switch (why it is disabled). */
  describedBy?: string;
  /** The accessible name when there is no visible `label` (admin: every toggle is named). */
  ariaLabel?: string;
  checked: boolean;
  disabled?: boolean;
  /** `sm` for a row of many switches (a day of the week). */
  size?: 'sm' | 'default';
  /** `settings` for a switch on the Physio Settings page (see SWITCH_VARIANT_CLASSES). */
  variant?: keyof typeof SWITCH_VARIANT_CLASSES;
  label?: ReactNode;
  onChange: (checked: boolean) => void;
}) {
  return (
    <label className="inline-flex items-center gap-2 text-sm text-foreground" htmlFor={id}>
      <SwitchPrimitive id={id} checked={checked} disabled={disabled} size={size} className={SWITCH_VARIANT_CLASSES[variant].root} thumbClassName={SWITCH_VARIANT_CLASSES[variant].thumb} aria-labelledby={labelledBy} aria-describedby={describedBy} aria-label={ariaLabel} onCheckedChange={onChange} />
      {label !== undefined && <span>{label}</span>}
    </label>
  );
}

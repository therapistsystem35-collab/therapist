import type { ReactNode } from 'react';
import { RadioPill, RadioPillGroup } from '@/components/ui/radio-pill-group';

export interface SettingsRadioPill {
  value: string;
  label: ReactNode;
}

/**
 * A short either-or choice drawn as one pill of equal halves (Filament's `appt-template-toggle` on the Reminders card):
 * the chosen half is the soft primary tint with an inset ring. `radiogroup` / `radio` semantics, so arrow keys move the choice.
 * Picking the half that is already chosen does nothing; `onChange` only fires for the other one, and the caller decides
 * whether the value follows (the group is controlled).
 */
export function SettingsRadioPills({ label, value, options, onChange }: { label: string; value: string; options: SettingsRadioPill[]; onChange: (value: string) => void }) {
  return (
    <RadioPillGroup aria-label={label} value={value} onValueChange={onChange}>
      {options.map((option) => (
        <RadioPill key={option.value} value={option.value}>
          {option.label}
        </RadioPill>
      ))}
    </RadioPillGroup>
  );
}

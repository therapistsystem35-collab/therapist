import type { ReactNode } from 'react';
import { Toggle } from '@/components/ui/toggle';
import { CheckIcon } from '@/components/common/icons';

export interface ToggleChipProps {
  pressed: boolean;
  onPressedChange: (pressed: boolean) => void;
  children: ReactNode;
  disabled?: boolean;
  id?: string;
}

/**
 * One on/off chip (aria-pressed), on shadcn's Toggle. Several sit side by side when more than one can be on at once
 * (clinic and private). For one choice out of a few, use `SegmentedControl` or `FilterChips`.
 */
export function ToggleChip({ pressed, onPressedChange, children, disabled = false, id }: ToggleChipProps) {
  return (
    <Toggle
      id={id}
      type="button"
      variant="outline"
      size="sm"
      pressed={pressed}
      disabled={disabled}
      onPressedChange={onPressedChange}
      className="rounded-full bg-background px-3 text-foreground data-[state=on]:border-primary data-[state=on]:bg-primary/12 data-[state=on]:text-primary"
    >
      {pressed ? <CheckIcon aria-hidden="true" /> : null}
      {children}
    </Toggle>
  );
}

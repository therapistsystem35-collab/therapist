import { useId, type ReactNode } from 'react';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';

export interface ChoiceOption {
  value: string;
  label: ReactNode;
  /** A muted line under the label that says what the choice does. */
  hint?: ReactNode;
  disabled?: boolean;
}

export interface ChoiceGroupProps {
  /** Names the group for a screen reader. */
  label: string;
  value: string;
  onChange: (value: string) => void;
  options: ChoiceOption[];
  disabled?: boolean;
}

/**
 * One choice out of a few, shown as selectable cards with an optional hint. Use it where a button row stood in for
 * radios (accept a request as patient or guardian, pick a category). For a short, hint-free switch, use
 * `SegmentedControl`.
 */
export function ChoiceGroup({ label, value, onChange, options, disabled = false }: ChoiceGroupProps) {
  const base = useId();

  return (
    <RadioGroup aria-label={label} value={value} disabled={disabled} onValueChange={onChange} className="flex flex-wrap gap-2">
      {options.map((option, index) => {
        const itemId = `${base}-${index}`;
        const hasHint = option.hint !== undefined && option.hint !== null && option.hint !== '';

        return (
          <label
            key={option.value}
            htmlFor={itemId}
            className="flex min-w-40 flex-1 cursor-pointer items-start gap-3 rounded-lg border border-border bg-background p-3 text-sm has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-primary/12 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60"
          >
            <RadioGroupItem id={itemId} value={option.value} disabled={option.disabled} />
            <span className="grid gap-0.5">
              <span className="font-medium text-foreground">{option.label}</span>
              {hasHint ? <span className="text-label text-muted-foreground">{option.hint}</span> : null}
            </span>
          </label>
        );
      })}
    </RadioGroup>
  );
}

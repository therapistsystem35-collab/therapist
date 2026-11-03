import { useId, type ReactNode } from 'react';
import { RadioGroup as RadioGroupPrimitive, RadioGroupItem } from '@/components/ui/radio-group';

export interface RadioOption {
  value: string;
  label: ReactNode;
  disabled?: boolean;
}

/** One of many. Arrow keys move between options. The group owns the layout of its options. */
export function RadioGroup({
  name,
  value,
  onChange,
  options,
  disabled = false,
}: {
  name: string;
  value: string;
  options: RadioOption[];
  disabled?: boolean;
  onChange: (value: string) => void;
}) {
  const baseId = useId();

  return (
    <RadioGroupPrimitive name={name} value={value} disabled={disabled} onValueChange={onChange} className="flex flex-col gap-2">
      {options.map((option, index) => {
        const itemId = `${baseId}-${index}`;

        return (
          <label key={option.value} htmlFor={itemId} className="inline-flex items-center gap-2 text-sm text-foreground">
            <RadioGroupItem id={itemId} value={option.value} disabled={option.disabled} />
            {option.label}
          </label>
        );
      })}
    </RadioGroupPrimitive>
  );
}

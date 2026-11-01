import type { ReactNode } from 'react';

export interface RadioOption {
  value: string;
  label: ReactNode;
  disabled?: boolean;
}

/** One of many. The group owns the layout of its options. */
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
  return (
    <div role="radiogroup" className="flex flex-col gap-2">
      {options.map((option) => (
        <label key={option.value} className="inline-flex items-center gap-2 text-control text-foreground">
          <input
            type="radio"
            name={name}
            value={option.value}
            className="size-4 accent-primary"
            checked={value === option.value}
            disabled={disabled || option.disabled}
            onChange={() => onChange(option.value)}
          />
          {option.label}
        </label>
      ))}
    </div>
  );
}

import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

export interface RadioOption {
  value: string;
  label: ReactNode;
  disabled?: boolean;
}

/**
 * RadioGroup — native radios in `div.tm-radio-group`, each row a `label.tm-checkbox-label`.
 * `inline` uses `.tm-radio-group--inline` (wraps on narrow screens).
 */
export function RadioGroup({
  name,
  value,
  onChange,
  options,
  label,
  inline = false,
  className,
}: {
  name: string;
  value: string;
  onChange: (value: string) => void;
  options: RadioOption[];
  label?: ReactNode;
  inline?: boolean;
  className?: string;
}) {
  return (
    <fieldset className={cn('tm-field', className)}>
      {label !== undefined && <legend className="tm-label">{label}</legend>}
      <div role="radiogroup" aria-label={typeof label === 'string' ? label : undefined} className={cn('tm-radio-group', inline && 'tm-radio-group--inline')}>
        {options.map((option) => (
          <label key={option.value} className="tm-checkbox-label">
            <input
              type="radio"
              name={name}
              value={option.value}
              checked={value === option.value}
              disabled={option.disabled}
              onChange={() => onChange(option.value)}
            />
            {option.label}
          </label>
        ))}
      </div>
    </fieldset>
  );
}

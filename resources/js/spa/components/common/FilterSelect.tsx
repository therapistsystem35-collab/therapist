import { useId } from 'react';
import { cn } from '@/lib/cn';
import { controlClass } from './control';

/** One option in a status, period, or type filter. */
export interface FilterOption {
  value: string;
  label: string;
}

/** Native select. Props: value, options, onChange. `label` names the control. */
export function FilterSelect({
  value,
  options,
  onChange,
  label,
}: {
  value: string;
  options: FilterOption[];
  onChange: (value: string) => void;
  label?: string;
}) {
  const id = useId();
  const accessibleName = label ?? 'Filter';

  return (
    <div className="grid gap-1">
      {label !== undefined ? (
        <label htmlFor={id} className="text-label text-muted-foreground">
          {label}
        </label>
      ) : null}
      <select
        id={id}
        value={value}
        aria-label={label === undefined ? accessibleName : undefined}
        onChange={(event) => onChange(event.target.value)}
        className={cn(controlClass, 'w-auto min-w-44')}
      >
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
    </div>
  );
}

/** The same choice as chips. Props: value, options, onChange. */
export function FilterChips({
  value,
  options,
  onChange,
  label = 'Filter',
}: {
  value: string;
  options: FilterOption[];
  onChange: (value: string) => void;
  label?: string;
}) {
  return (
    <div role="group" aria-label={label} className="flex flex-wrap gap-2">
      {options.map((option) => {
        const selected = option.value === value;

        return (
          <button
            key={option.value}
            type="button"
            aria-pressed={selected}
            onClick={() => onChange(option.value)}
            className={
              selected
                ? 'h-control rounded-full bg-primary px-3 text-sm font-medium text-white focus-visible:shadow-focus'
                : 'h-control rounded-full border border-border bg-surface px-3 text-sm font-medium focus-visible:shadow-focus'
            }
          >
            {option.label}
          </button>
        );
      })}
    </div>
  );
}

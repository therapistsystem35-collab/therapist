import type { ReactNode } from 'react';

export interface SegmentOption {
  value: string;
  label: ReactNode;
}

/** Small view switch. Props: value, options, onChange. */
export function SegmentedControl({
  value,
  options,
  onChange,
  label = 'View',
}: {
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
  label?: string;
}) {
  return (
    <div role="group" aria-label={label} className="inline-flex flex-wrap gap-1 rounded-control border border-border bg-surface p-1">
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
                ? 'rounded-[calc(var(--radius-control)-2px)] bg-primary px-3 py-1.5 text-sm font-medium text-white focus-visible:shadow-focus'
                : 'rounded-[calc(var(--radius-control)-2px)] px-3 py-1.5 text-sm font-medium focus-visible:shadow-focus'
            }
          >
            {option.label}
          </button>
        );
      })}
    </div>
  );
}

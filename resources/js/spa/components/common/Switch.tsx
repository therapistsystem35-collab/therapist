import type { ReactNode } from 'react';

/** Switch. Track and focus come from the theme tokens. */
export function Switch({
  checked,
  onChange,
  label,
  id,
  disabled = false,
}: {
  id?: string;
  checked: boolean;
  disabled?: boolean;
  label?: ReactNode;
  onChange: (checked: boolean) => void;
}) {
  return (
    <label className="inline-flex items-center gap-2 text-control text-foreground" htmlFor={id}>
      <input
        id={id}
        type="checkbox"
        role="switch"
        checked={checked}
        disabled={disabled}
        aria-checked={checked ? 'true' : 'false'}
        className="peer sr-only"
        onChange={(event) => onChange(event.target.checked)}
      />
      <span
        aria-hidden="true"
        className="relative h-5 w-9 rounded-full bg-[color-mix(in_srgb,var(--muted-foreground)_35%,var(--background))] after:absolute after:left-0.5 after:top-0.5 after:size-4 after:rounded-full after:bg-surface after:shadow-control after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-4 peer-focus-visible:shadow-focus peer-disabled:opacity-60"
      />
      {label !== undefined && <span>{label}</span>}
    </label>
  );
}

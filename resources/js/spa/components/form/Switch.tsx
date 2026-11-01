import type { ReactNode } from 'react';

/** Switch. Track and focus come from the shared toggle styles, not a className. */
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
    <label className="tm-toggle" htmlFor={id}>
      <input
        id={id}
        type="checkbox"
        role="switch"
        checked={checked}
        disabled={disabled}
        aria-checked={checked ? 'true' : 'false'}
        onChange={(event) => onChange(event.target.checked)}
      />
      <span className="tm-toggle__track" aria-hidden="true" />
      {label !== undefined && <span className="tm-toggle__text">{label}</span>}
    </label>
  );
}

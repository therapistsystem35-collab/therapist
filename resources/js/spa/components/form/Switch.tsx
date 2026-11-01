import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * Switch — the Pattern A toggle from form-modal.css (`label.tm-toggle`).
 * The track is a sibling of a visually hidden checkbox, which is what the CSS keys off.
 */
export function Switch({
  checked,
  onChange,
  label,
  id,
  disabled = false,
  labelledBy,
  className,
}: {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label?: ReactNode;
  id?: string;
  disabled?: boolean;
  labelledBy?: string;
  className?: string;
}) {
  return (
    <label className={cn('tm-toggle', className)} htmlFor={id}>
      <input
        id={id}
        type="checkbox"
        role="switch"
        checked={checked}
        disabled={disabled}
        aria-checked={checked ? 'true' : 'false'}
        aria-labelledby={labelledBy}
        onChange={(event) => onChange(event.target.checked)}
      />
      <span className="tm-toggle__track" aria-hidden="true" />
      {label !== undefined && <span className="tm-toggle__text">{label}</span>}
    </label>
  );
}

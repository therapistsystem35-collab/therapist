import { forwardRef, type InputHTMLAttributes, type ReactNode } from 'react';
import { cn } from '../../lib/cn';

/** Checkbox — `label.tm-checkbox-label` around a native checkbox. Accent follows the panel primary. */
export const Checkbox = forwardRef<HTMLInputElement, Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & { label?: ReactNode }>(
  function Checkbox({ label, className, id, ...rest }, ref) {
    return (
      <label className={cn('tm-checkbox-label', className)} htmlFor={id}>
        <input ref={ref} id={id} type="checkbox" {...rest} />
        {label}
      </label>
    );
  },
);

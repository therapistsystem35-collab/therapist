import { forwardRef, type InputHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/**
 * DatePicker — the date field the panels already use: `input[type=date].tm-input`.
 * Appointments keep the FullCalendar `Calendar` component; this is the form control.
 */
export const DatePicker = forwardRef<HTMLInputElement, Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & { invalid?: boolean }>(
  function DatePicker({ invalid = false, className, ...rest }, ref) {
    return (
      <input
        ref={ref}
        type="date"
        className={cn('tm-input', (invalid || rest['aria-invalid'] === 'true' || rest['aria-invalid'] === true) && 'is-invalid', className)}
        {...rest}
      />
    );
  },
);

import { forwardRef, type ReactNode, type SelectHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/**
 * Select — `select.tm-input`. The chevron, padding, and focus ring are the existing select rules.
 * Option lists for country, nationality, and timezone stay on their own components.
 */
export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement> & { invalid?: boolean; children?: ReactNode }>(
  function Select({ invalid = false, className, children, ...rest }, ref) {
    return (
      <select ref={ref} className={cn('tm-input', (invalid || rest['aria-invalid'] === 'true' || rest['aria-invalid'] === true) && 'is-invalid', className)} {...rest}>
        {children}
      </select>
    );
  },
);

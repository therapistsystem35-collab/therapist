import type { LabelHTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

/** Label — `label.tm-label`, with the existing required asterisk `span.tm-required`. */
export function Label({
  required = false,
  className,
  children,
  ...rest
}: LabelHTMLAttributes<HTMLLabelElement> & { required?: boolean; children?: ReactNode }) {
  return (
    <label className={cn('tm-label', className)} {...rest}>
      {children}
      {required && <span className="tm-required"> *</span>}
    </label>
  );
}

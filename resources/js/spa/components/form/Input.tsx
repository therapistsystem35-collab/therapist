import { forwardRef, type InputHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/** Input — `input.tm-input`. Invalid state is the existing `.is-invalid` border. */
export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement> & { invalid?: boolean }>(
  function Input({ invalid = false, className, ...rest }, ref) {
    return <input ref={ref} className={cn('tm-input', (invalid || rest['aria-invalid'] === 'true' || rest['aria-invalid'] === true) && 'is-invalid', className)} {...rest} />;
  },
);

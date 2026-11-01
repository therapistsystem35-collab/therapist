import { forwardRef, type InputHTMLAttributes } from 'react';
import { controlClass } from '../ui/control';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style'> & {
  invalid?: boolean;
};

/** Text field. Height, padding, radius, and focus come from the theme tokens. */
export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ invalid = false, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <input ref={ref} className={controlClass} {...rest} aria-invalid={ariaInvalid || undefined} />;
});

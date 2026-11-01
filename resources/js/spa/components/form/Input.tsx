import { forwardRef, type InputHTMLAttributes } from 'react';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style'> & {
  invalid?: boolean;
};

/** Text field. Height, padding, radius, and focus come from tokens.css (`.tm-input`). */
export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ invalid = false, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <input ref={ref} className={ariaInvalid ? 'tm-input is-invalid' : 'tm-input'} {...rest} />;
});

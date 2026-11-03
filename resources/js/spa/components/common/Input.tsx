import { forwardRef, type InputHTMLAttributes } from 'react';
import { Input as UiInput } from '@/components/ui/input';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style'> & {
  invalid?: boolean;
};

/** Text field, on shadcn's Input. `invalid` sets aria-invalid, which draws the error border. */
export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ invalid = false, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <UiInput ref={ref} {...rest} aria-invalid={ariaInvalid || undefined} />;
});

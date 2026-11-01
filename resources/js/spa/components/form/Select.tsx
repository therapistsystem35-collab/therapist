import { forwardRef, type ReactNode, type SelectHTMLAttributes } from 'react';
import { controlClass } from '../ui/control';

type SelectProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'className' | 'style'> & {
  invalid?: boolean;
  children?: ReactNode;
};

/** Choice field. Same height and focus as Input. */
export const Select = forwardRef<HTMLSelectElement, SelectProps>(function Select({ invalid = false, children, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return (
    <select ref={ref} className={controlClass} {...rest} aria-invalid={ariaInvalid || undefined}>
      {children}
    </select>
  );
});

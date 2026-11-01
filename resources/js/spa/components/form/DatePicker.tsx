import { forwardRef, type InputHTMLAttributes } from 'react';
import { controlClass } from '../ui/control';

type DatePickerProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'type'> & {
  invalid?: boolean;
};

/** Date field. Same height and focus as Input. Appointments keep the calendar component. */
export const DatePicker = forwardRef<HTMLInputElement, DatePickerProps>(function DatePicker({ invalid = false, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <input ref={ref} type="date" className={controlClass} {...rest} aria-invalid={ariaInvalid || undefined} />;
});

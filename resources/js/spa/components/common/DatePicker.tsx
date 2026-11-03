import { forwardRef, type InputHTMLAttributes } from 'react';
import { Input } from './Input';

type DatePickerProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'type'> & {
  invalid?: boolean;
};

/** Date field: a native type="date" Input. Appointments keep the calendar component. */
export const DatePicker = forwardRef<HTMLInputElement, DatePickerProps>(function DatePicker(props, ref) {
  return <Input ref={ref} type="date" {...props} />;
});

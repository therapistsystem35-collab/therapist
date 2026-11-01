import { forwardRef, type InputHTMLAttributes, type ReactNode } from 'react';

type CheckboxProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'type'> & {
  label?: ReactNode;
};

/** Checkbox. The box is the control. A label string is optional. */
export const Checkbox = forwardRef<HTMLInputElement, CheckboxProps>(function Checkbox({ label, id, ...rest }, ref) {
  return (
    <label className="tm-checkbox-label" htmlFor={id}>
      <input ref={ref} id={id} type="checkbox" {...rest} />
      {label}
    </label>
  );
});

import { forwardRef, type InputHTMLAttributes, type ReactNode } from 'react';

type CheckboxProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'type'> & {
  label?: ReactNode;
};

/** Checkbox. The box is the control. A label string is optional. */
export const Checkbox = forwardRef<HTMLInputElement, CheckboxProps>(function Checkbox({ label, id, ...rest }, ref) {
  return (
    <label className="inline-flex items-center gap-2 text-control text-foreground" htmlFor={id}>
      <input ref={ref} id={id} type="checkbox" className="size-4 accent-primary" {...rest} />
      {label}
    </label>
  );
});

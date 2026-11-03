import type { LabelHTMLAttributes, ReactNode } from 'react';

type LabelProps = Omit<LabelHTMLAttributes<HTMLLabelElement>, 'className' | 'style'> & {
  required?: boolean;
  children?: ReactNode;
};

/** Label. The required mark is part of the label. */
export function Label({ required = false, children, ...rest }: LabelProps) {
  return (
    <label className="text-label font-medium text-foreground" {...rest}>
      {children}
      {required && (
        <span className="text-danger" aria-hidden="true">
          {' '}
          *
        </span>
      )}
    </label>
  );
}

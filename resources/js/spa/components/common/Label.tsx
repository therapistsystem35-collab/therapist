import type { LabelHTMLAttributes, ReactNode } from 'react';
import { Label as UiLabel } from '@/components/ui/label';

type LabelProps = Omit<LabelHTMLAttributes<HTMLLabelElement>, 'className' | 'style'> & {
  required?: boolean;
  children?: ReactNode;
};

/** Label, on shadcn's Label. The required mark is part of the label. */
export function Label({ required = false, children, ...rest }: LabelProps) {
  return (
    <UiLabel className="gap-1 text-label text-foreground" {...rest}>
      {children}
      {required && (
        <span className="text-destructive" aria-hidden="true">
          *
        </span>
      )}
    </UiLabel>
  );
}

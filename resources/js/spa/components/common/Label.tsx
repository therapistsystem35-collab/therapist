import type { LabelHTMLAttributes, ReactNode } from 'react';
import { Label as UiLabel } from '@/components/ui/label';
import { useT } from '@/lib/i18n/I18nProvider';

type LabelProps = Omit<LabelHTMLAttributes<HTMLLabelElement>, 'className' | 'style'> & {
  required?: boolean;
  /** Adds a muted "(optional)" after the text. */
  optional?: boolean;
  children?: ReactNode;
};

/** Label, on shadcn's Label. The required mark is part of the label. */
export function Label({ required = false, optional = false, children, ...rest }: LabelProps) {
  const { t } = useT();
  return (
    <UiLabel className="gap-1 text-label text-foreground" {...rest}>
      {children}
      {optional && <span className="font-normal text-muted-foreground">({t('kit.optional')})</span>}
      {required && (
        <span className="text-destructive" aria-hidden="true">
          *
        </span>
      )}
    </UiLabel>
  );
}

import { cloneElement, isValidElement, type ReactElement, type ReactNode } from 'react';
import { Field as UiField, FieldDescription } from '@/components/ui/field';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { FormFieldError, fieldErrorId } from './FormFieldError';
import { InfoTip } from './InfoTip';
import { Label } from './Label';

/**
 * The only place a label, hint, and error are attached to a control, on shadcn's Field.
 * Sets aria-invalid, aria-describedby and (for a `required` field) aria-required on the child control.
 * `full` spans both columns of Grid. `info` adds an "i" tip after the label that explains the field in plain words
 * (outside the <label>, so opening it never moves focus into the control).
 */
export function Field({
  id,
  label,
  required = false,
  optional = false,
  hint,
  info,
  error,
  full = false,
  children,
}: {
  id?: string;
  label?: ReactNode;
  required?: boolean;
  optional?: boolean;
  hint?: ReactNode;
  /** Plain-language help shown in a tooltip beside the label. */
  info?: ReactNode;
  error?: string | null;
  full?: boolean;
  children: ReactNode;
}) {
  const { t } = useT();
  const invalid = Boolean(error);
  const describedBy = invalid && id ? fieldErrorId(id) : undefined;
  const control = isValidElement(children)
    ? cloneElement(children as ReactElement<{ id?: string; invalid?: boolean; 'aria-invalid'?: boolean; 'aria-describedby'?: string; 'aria-required'?: boolean }>, {
        ...(id ? { id: (children.props as { id?: string }).id ?? id } : {}),
        'aria-invalid': invalid ? true : undefined,
        'aria-describedby': describedBy,
        ...(required ? { 'aria-required': true } : {}),
        ...(typeof (children as ReactElement).type === 'function' ? { invalid } : {}),
      })
    : children;

  return (
    <UiField data-invalid={invalid || undefined} className={cn('gap-1', full && 'sm:col-span-2')}>
      {label !== undefined && info === undefined && (
        <Label htmlFor={id} required={required} optional={optional}>
          {label}
        </Label>
      )}
      {label !== undefined && info !== undefined && (
        <div className="flex items-center gap-1">
          <Label htmlFor={id} required={required} optional={optional}>
            {label}
          </Label>
          <InfoTip label={typeof label === 'string' ? t('kit.about_field', { field: label }) : t('kit.about_this_field')} align="start">
            {info}
          </InfoTip>
        </div>
      )}
      {control}
      {hint !== undefined && hint !== null && hint !== '' && <FieldDescription className="text-label nth-last-2:mt-0">{hint}</FieldDescription>}
      {id !== undefined && <FormFieldError field={id} error={error} />}
    </UiField>
  );
}

import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';
import { FormFieldError } from './FormFieldError';
import { Label } from './Label';

/**
 * Field — `div.tm-field` (and `.tm-field--full` to span a `tm-grid`).
 * Label, hint (`.tm-field-hint`), and `FormFieldError` sit in the order the modals use.
 */
export function Field({
  id,
  label,
  required = false,
  hint,
  error,
  full = false,
  className,
  children,
}: {
  id?: string;
  label?: ReactNode;
  required?: boolean;
  hint?: ReactNode;
  error?: string | null;
  full?: boolean;
  className?: string;
  children: ReactNode;
}) {
  return (
    <div className={cn('tm-field', full && 'tm-field--full', className)}>
      {label !== undefined && (
        <Label htmlFor={id} required={required}>
          {label}
        </Label>
      )}
      {children}
      {hint !== undefined && hint !== null && hint !== '' && <p className="tm-field-hint">{hint}</p>}
      {id !== undefined && <FormFieldError field={id} error={error} />}
    </div>
  );
}

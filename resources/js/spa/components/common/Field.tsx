import { cloneElement, isValidElement, type ReactElement, type ReactNode } from 'react';
import { FormFieldError, fieldErrorId } from './FormFieldError';
import { Label } from './Label';

/**
 * The only place a label, hint, and error are attached to a control.
 * Sets aria-invalid and aria-describedby on the child control.
 * `full` spans both columns of Grid.
 */
export function Field({
  id,
  label,
  required = false,
  hint,
  error,
  full = false,
  children,
}: {
  id?: string;
  label?: ReactNode;
  required?: boolean;
  hint?: ReactNode;
  error?: string | null;
  full?: boolean;
  children: ReactNode;
}) {
  const invalid = Boolean(error);
  const describedBy = invalid && id ? fieldErrorId(id) : undefined;
  const control = isValidElement(children)
    ? cloneElement(children as ReactElement<{ id?: string; invalid?: boolean; 'aria-invalid'?: boolean; 'aria-describedby'?: string }>, {
        ...(id ? { id: (children.props as { id?: string }).id ?? id } : {}),
        'aria-invalid': invalid ? true : undefined,
        'aria-describedby': describedBy,
        ...(typeof (children as ReactElement).type === 'function' ? { invalid } : {}),
      })
    : children;

  return (
    <div className={`flex flex-col gap-1 ${full ? 'sm:col-span-2' : ''}`}>
      {label !== undefined && (
        <Label htmlFor={id} required={required}>
          {label}
        </Label>
      )}
      {control}
      {hint !== undefined && hint !== null && hint !== '' && <p className="text-label text-muted-foreground">{hint}</p>}
      {id !== undefined && <FormFieldError field={id} error={error} />}
    </div>
  );
}

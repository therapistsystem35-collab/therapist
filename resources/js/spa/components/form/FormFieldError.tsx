import { cn } from '../../lib/cn';

/**
 * FormFieldError — React port of resources/views/components/form-field-error.blade.php
 * + App\Core\Support\FormFieldA11y.
 *
 *   span#{errorId}.tm-error role=alert   (always rendered so aria-describedby targets exist; hidden when no error)
 *
 * Put `fieldA11y(key, error)` on the control that owns the error:
 *   <input {...fieldA11y('phone', errors.phone?.message)} />
 */
export function fieldErrorId(fieldKey: string): string {
  return `${fieldKey.replace(/[._]/g, '-')}-error`;
}

export function fieldA11y(fieldKey: string, error?: string | null): { 'aria-invalid': 'true' | 'false'; 'aria-describedby'?: string } {
  return error ? { 'aria-invalid': 'true', 'aria-describedby': fieldErrorId(fieldKey) } : { 'aria-invalid': 'false' };
}

export function FormFieldError({ field, error, className }: { field: string; error?: string | null; className?: string }) {
  return (
    <span id={fieldErrorId(field)} role="alert" className={cn('tm-error', className)} hidden={!error} aria-hidden={error ? undefined : 'true'}>
      {error ?? ''}
    </span>
  );
}

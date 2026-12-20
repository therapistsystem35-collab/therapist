/**
 * FormFieldError — the error text a Field attaches to its control.
 * Always rendered so aria-describedby targets exist; hidden when there is no error.
 * (shadcn's FieldError unmounts when empty, so it is not used here.)
 */
export function fieldErrorId(fieldKey: string): string {
  return `${fieldKey.replace(/[._]/g, '-')}-error`;
}

export function fieldA11y(fieldKey: string, error?: string | null): { 'aria-invalid': 'true' | 'false'; 'aria-describedby'?: string } {
  return error ? { 'aria-invalid': 'true', 'aria-describedby': fieldErrorId(fieldKey) } : { 'aria-invalid': 'false' };
}

export function FormFieldError({ field, error }: { field: string; error?: string | null }) {
  return (
    <span
      id={fieldErrorId(field)}
      role="alert"
      data-slot="field-error"
      className="text-error font-normal text-destructive"
      hidden={!error}
      aria-hidden={error ? undefined : 'true'}
    >
      {error ?? ''}
    </span>
  );
}

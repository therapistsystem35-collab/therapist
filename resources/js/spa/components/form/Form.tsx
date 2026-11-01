import type { FormHTMLAttributes, ReactNode } from 'react';
import { FormProvider, useFormContext, type FieldValues, type UseFormReturn } from 'react-hook-form';
import { fieldA11y } from './FormFieldError';

/**
 * Form — a `<form>` plus React Hook Form context for `useFormField`.
 * It does not set `noValidate`. Field errors keep today's names (client or a 422 response).
 */
export function Form<T extends FieldValues>({
  form,
  children,
  ...rest
}: { form: UseFormReturn<T>; children: ReactNode } & Omit<FormHTMLAttributes<HTMLFormElement>, 'children'>) {
  return (
    <FormProvider {...form}>
      <form {...rest}>{children}</form>
    </FormProvider>
  );
}

/**
 * Register a named field and attach the existing aria-invalid / aria-describedby pair.
 * Spread `field` onto Input, Textarea, Select, or DatePicker. Pass `error` to Field.
 */
export function useFormField(name: string) {
  const form = useFormContext();
  const error = messageOf(form.formState.errors[name]);
  return { field: { ...form.register(name), ...fieldA11y(name, error), invalid: Boolean(error) }, error };
}

function messageOf(error: unknown): string | null {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string') {
    return error.message;
  }
  return null;
}

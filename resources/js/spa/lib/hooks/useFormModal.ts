import { useRef, useState } from 'react';
import type { FieldErrors } from '../api/mutation';

/** The part of a `useApiMutation({ form: true })` result a form modal drives. */
export interface FormMutation<TVariables, TData> {
  mutate: (variables: TVariables, options?: { onSuccess?: (data: TData) => void; onError?: () => void }) => void;
  reset: () => void;
  isPending: boolean;
  fieldErrors: FieldErrors;
}

export interface FormModalState<TFields, TTarget> {
  open: boolean;
  fields: TFields;
  /** The record being edited, as passed to `openWith`; null for a new one. */
  target: TTarget | null;
  /** The 422 messages of the last save, by field name. */
  errors: FieldErrors;
  pending: boolean;
  set: (patch: Partial<TFields>) => void;
  /** Opens with these fields (or the empty ones) and no errors from an earlier attempt. */
  openWith: (fields?: TFields, target?: TTarget) => void;
  /** Ignored while a save is running. */
  close: () => void;
  submit: () => void;
  /** `submit` with callbacks for this attempt only, e.g. closing a confirm step on top of the modal. */
  submitWith: (after: { onSuccess?: () => void; onError?: () => void }) => void;
  /** Spread onto `<FormModal>`. */
  modal: { open: boolean; onClose: () => void; onSubmit: () => void; busy: boolean; locked: boolean };
}

/**
 * The state of one form modal on top of a `useApiMutation({ form: true })` write: the field values, the
 * record being edited, the server's field errors and the reset between openings. The mutation owns the
 * toasts and the cache refresh. A failed save keeps the modal open with the typed values; a successful
 * one closes it and calls `onSaved`.
 *
 *   const edit = useFormModal(useUpdateAdmin(), { empty: emptyFields, variables: (fields, admin) => ({ id: admin?.id ?? '', ...fields }) });
 *   <Button onClick={() => edit.openWith(toFields(row), row)} />
 *   <FormModal title="Edit admin" submitLabel="Save" {...edit.modal}>
 *     <Field error={edit.errors.email}><Input value={edit.fields.email} onChange={(e) => edit.set({ email: e.target.value })} /></Field>
 *   </FormModal>
 */
export function useFormModal<TFields extends object, TVariables, TData = unknown, TTarget = never>(
  mutation: FormMutation<TVariables, TData>,
  {
    empty,
    variables,
    onSaved,
  }: {
    empty: () => TFields;
    variables: (fields: TFields, target: TTarget | null) => TVariables;
    onSaved?: (data: TData) => void;
  },
): FormModalState<TFields, TTarget> {
  const [open, setOpen] = useState(false);
  const [fields, setFields] = useState<TFields>(empty);
  const [target, setTarget] = useState<TTarget | null>(null);
  const pending = mutation.isPending;
  // `pending` comes from the last render, so two clicks in the same frame both see false. This ref is set
  // before mutate and cleared when the attempt settles, so a double click sends one request.
  const inFlight = useRef(false);

  const openWith = (next?: TFields, nextTarget?: TTarget) => {
    // reset() detaches a running attempt, whose callbacks then never clear the guard.
    inFlight.current = false;
    mutation.reset();
    setFields(next ?? empty());
    setTarget(nextTarget ?? null);
    setOpen(true);
  };

  const close = () => {
    if (pending) {
      return;
    }
    mutation.reset();
    setOpen(false);
  };

  const submitWith = (after: { onSuccess?: () => void; onError?: () => void }) => {
    if (pending || inFlight.current) {
      return;
    }
    inFlight.current = true;
    mutation.mutate(variables(fields, target), {
      onSuccess: (data) => {
        inFlight.current = false;
        mutation.reset();
        setOpen(false);
        after.onSuccess?.();
        onSaved?.(data);
      },
      onError: () => {
        inFlight.current = false;
        after.onError?.();
      },
    });
  };
  const submit = () => submitWith({});

  return {
    open,
    fields,
    target,
    errors: mutation.fieldErrors,
    pending,
    set: (patch) => setFields((current) => ({ ...current, ...patch })),
    openWith,
    close,
    submit,
    submitWith,
    modal: { open, onClose: close, onSubmit: submit, busy: pending, locked: pending },
  };
}

import { useMutation, useQueryClient, type QueryKey } from '@tanstack/react-query';
import { t } from '../i18n/t';
import { toast } from '../toast/toast';
import { isSessionError } from './errorPolicy';
import { axiosFieldErrors, axiosMessage } from './errors';

export type FieldErrors = Record<string, string>;

export type FailureToast = { title: string; body: string };

/** What a save toasts: a title (success), or a full toast when the answer says it only partly worked. */
export type SuccessToast = string | { title: string; body?: string; status: 'success' | 'info' | 'warning' | 'danger' };

/**
 * The toast of a failed save. A form's 422 asks to fix the fields (they show the messages); any
 * other failure gets `failureTitle` with the server message. Session failures stay quiet: the API
 * client sends the user to login.
 */
export function mutationFailure(error: unknown, failureTitle: string, form: boolean): FailureToast | null {
  if (isSessionError(error)) return null;

  const messages = form ? Object.values(axiosFieldErrors(error)) : [];
  if (messages.length > 0) {
    return { title: t('kit.request_failed.fields'), body: messages.slice(0, 4).join('\n') };
  }

  return { title: failureTitle, body: axiosMessage(error) };
}

/**
 * A call to the API that owns its toasts and cache refresh. `form: true` exposes the 422 bag as
 * `fieldErrors`; it clears on the next attempt and on `reset()`. Pages pass per-call callbacks
 * (`mutate(vars, { onSuccess })`) for their own follow-up, such as closing a modal. A lookup or
 * preview that saves nothing passes `success: null`: only a failure toasts.
 */
export function useApiMutation<TVariables = void, TData = unknown>({
  mutationFn,
  invalidates = [],
  success,
  failure,
  form = false,
  toastId,
}: {
  mutationFn: (variables: TVariables) => Promise<TData>;
  /** Keys to refresh after success; prefixes refresh every query under them. */
  invalidates?: readonly QueryKey[];
  /**
   * One toast per save, or `null` for none. A function may read the answer (a server title, a
   * warning about a part that failed) and return `null` when that answer needs no toast.
   */
  success: string | null | ((variables: TVariables, data: TData) => SuccessToast | null);
  failure: string;
  form?: boolean;
  /**
   * A fixed id for the success toast: a second success while the first is still up replaces it instead of
   * stacking another one (a create answered twice shows one "created" toast).
   */
  toastId?: string;
}) {
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn,
    onSuccess: (data, variables) => {
      const shown = typeof success === 'function' ? success(variables, data) : success;
      if (shown !== null) {
        const shownToast = typeof shown === 'string' ? { title: shown, status: 'success' as const } : shown;
        toast(toastId === undefined ? shownToast : { ...shownToast, id: toastId });
      }
      for (const queryKey of invalidates) {
        void queryClient.invalidateQueries({ queryKey });
      }
    },
    onError: (error) => {
      const shown = mutationFailure(error, failure, form);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });

  return { ...mutation, fieldErrors: form ? axiosFieldErrors(mutation.error) : ({} as FieldErrors) };
}

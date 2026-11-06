import { useMutation, useQueryClient, type QueryKey } from '@tanstack/react-query';
import { t } from '../i18n/t';
import { toast } from '../toast/toast';
import { isSessionError } from './errorPolicy';
import { axiosFieldErrors, axiosMessage } from './errors';

export type FieldErrors = Record<string, string>;

export type FailureToast = { title: string; body: string };

/** What a save toasts: a title (success), or a full toast when the answer says it only partly worked. */
export type SuccessToast = string | { title: string; body?: string; status: 'success' | 'warning' | 'danger' };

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
 * A write to the API that owns its toasts and cache refresh. `form: true` exposes the 422 bag as
 * `fieldErrors`; it clears on the next attempt and on `reset()`. Pages pass per-call callbacks
 * (`mutate(vars, { onSuccess })`) for their own follow-up, such as closing a modal.
 */
export function useApiMutation<TVariables = void, TData = unknown>({
  mutationFn,
  invalidates = [],
  success,
  failure,
  form = false,
}: {
  mutationFn: (variables: TVariables) => Promise<TData>;
  /** Keys to refresh after success; prefixes refresh every query under them. */
  invalidates?: readonly QueryKey[];
  /** One toast per save: a function may read the answer, e.g. to warn about a part that failed. */
  success: string | ((variables: TVariables, data: TData) => SuccessToast);
  failure: string;
  form?: boolean;
}) {
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn,
    onSuccess: (data, variables) => {
      const shown = typeof success === 'function' ? success(variables, data) : success;
      toast(typeof shown === 'string' ? { title: shown, status: 'success' } : shown);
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

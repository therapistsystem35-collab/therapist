import { useMutation } from '@tanstack/react-query';
import { toast } from '../toast/toast';
import { isSessionError } from './errorPolicy';

/**
 * A short-lived link to one stored file, for opening or downloading it. Not an edit: no success toast
 * and nothing to refresh. A failure toasts `failureTitle`; an expired session stays quiet (the API
 * client sends the user to login).
 */
export function useDocumentUrl<TVariables>(fetchUrl: (variables: TVariables) => Promise<string>, failureTitle: string) {
  return useMutation({
    mutationFn: fetchUrl,
    onError: (error) => {
      if (!isSessionError(error)) toast({ title: failureTitle, status: 'danger' });
    },
  });
}

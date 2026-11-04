import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';
import { t } from '../i18n/t';
import { toast } from '../toast/toast';
import { axiosMessage } from './errors';
import { shouldRetryQuery, shouldToastMutationError, shouldToastQueryError } from './errorPolicy';

/**
 * The SPA's one QueryClient. Safety nets for pages that do not handle a failure themselves:
 * a query that fails with nothing on screen and a mutation without onError each raise a toast.
 * Session failures (401/419) never toast: the API client sends the user to login.
 */
export function createQueryClient(): QueryClient {
  return new QueryClient({
    queryCache: new QueryCache({
      onError: (error, query) => {
        if (shouldToastQueryError(error, query.state.data !== undefined)) {
          toast({ id: 'tl-query-error', title: t('kit.request_failed.load'), status: 'danger' });
        }
      },
    }),
    mutationCache: new MutationCache({
      onError: (error, _variables, _onMutateResult, mutation) => {
        if (shouldToastMutationError(error, mutation.options.onError !== undefined)) {
          toast({ id: 'tl-mutation-error', title: axiosMessage(error) || t('kit.request_failed.save'), status: 'danger' });
        }
      },
    }),
    defaultOptions: {
      queries: { retry: shouldRetryQuery },
    },
  });
}

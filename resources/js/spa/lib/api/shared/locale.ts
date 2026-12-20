import type { Locale } from '../../i18n/translator';
import { api } from '../client';
import { useApiMutation } from '../mutation';

/** PUT /api/locale: saves the UI language (tl_locale cookie). The caller reloads on success; a failure toasts `failure`. */
export function useSaveLocale(failure: string) {
  return useApiMutation({
    mutationFn: async (locale: Locale) => (await api.put<{ data: { locale: Locale } }>('/locale', { locale })).data,
    success: null,
    failure,
  });
}

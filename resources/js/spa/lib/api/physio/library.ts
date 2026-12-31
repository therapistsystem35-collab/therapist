import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { AssessmentCategoryNodeData, AssessmentDocumentData } from '../generated/api';

/**
 * The physio Library, read-only: /api/physio/library/* (PhysioLibraryController). The category tree arrives flat
 * (build it from `key` / `parent_key`); documents load per category, or as a search across every category.
 */

export type LibraryCategory = AssessmentCategoryNodeData;
export type LibraryDocument = AssessmentDocumentData;

/** Admins rarely change the tree, so a visit within five minutes of the last load reuses it instead of asking again. */
export function useLibraryCategories() {
  return useQuery({
    queryKey: queryKeys.physio.libraryCategories,
    staleTime: 5 * 60_000,
    queryFn: async ({ signal }) => (await api.get<{ data: LibraryCategory[] }>('/physio/library', { signal })).data.data,
  });
}

/**
 * A folder's own documents, or a search across every category (`search` wins). The folder is asked for by its
 * EncryptedId (`category`) and cached by its stable `categoryKey`, so a refetch of the tree (new ids) keeps the cache.
 */
export function useLibraryDocuments(params: { category: string; categoryKey: string; search: string }) {
  return useQuery({
    queryKey: queryKeys.physio.libraryFiles({ category: params.categoryKey, search: params.search }),
    enabled: params.category !== '' || params.search !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: LibraryDocument[] }>('/physio/library/files', {
      params: params.search !== '' ? { search: params.search } : { category: params.category },
      signal,
    })).data.data,
    placeholderData: keepPreviousData,
  });
}

/** A five-minute link to the document; `inline` opens a PDF or image in the tab instead of saving it. */
export function useLibraryDocumentUrl() {
  return useDocumentUrl(
    async ({ id, inline }: { id: string; inline: boolean }) =>
      (await api.get<{ data: { url: string } }>(apiUrl('/physio/library/files', id, 'url'), { params: { inline: inline ? 1 : undefined } })).data.data.url,
    t('physio.library_page.could_not_open_file'),
  );
}

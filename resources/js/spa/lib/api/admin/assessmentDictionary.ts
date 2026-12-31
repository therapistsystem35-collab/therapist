import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, RangePageMeta, Updated } from '../types';
import type { AssessmentCategoryNodeData, AssessmentDocumentData, AssessmentUploadLimitsData } from '../generated/api';

/**
 * Admin assessment dictionary: /api/admin/assessment-dictionary/* (AdminAssessmentDictionaryController). Categories
 * arrive flat (the page builds the tree from `key` / `parent_key`; `id`s are for requests only); documents a page at a time. Every write refreshes the whole
 * area. A category that still holds subcategories or files answers 422 on `category`.
 */

export type AssessmentCategory = AssessmentCategoryNodeData;
export type AssessmentDocument = AssessmentDocumentData;
export type AssessmentUploadLimits = AssessmentUploadLimitsData;

export type AssessmentCategoryList = { data: AssessmentCategory[]; meta: AssessmentUploadLimits };
export type AssessmentDocumentPage = { data: AssessmentDocument[]; meta: RangePageMeta };

export type AssessmentCategoryFields = { name: string; parent_id: string | null };

export type AssessmentDocumentFields = {
  category_id: string;
  title: string;
  description: string;
  sort_order: number;
  /** A new document; required on upload, and on edit it replaces the stored one. */
  file: File | null;
};

const BASE = '/admin/assessment-dictionary';
const CATEGORIES = `${BASE}/categories`;
const FILES = `${BASE}/files`;
const refreshArea = [queryKeys.admin.assessmentDictionaryRoot] as const;

export function useAssessmentCategories() {
  return useQuery({
    queryKey: queryKeys.admin.assessmentCategories,
    queryFn: async ({ signal }) => (await api.get<AssessmentCategoryList>(CATEGORIES, { signal })).data,
  });
}

export function useAssessmentDocuments(filters: { search: string; category: string; page: number }) {
  return useQuery({
    queryKey: queryKeys.admin.assessmentFiles(filters),
    queryFn: async ({ signal }) => (await api.get<AssessmentDocumentPage>(FILES, {
      params: { search: filters.search || undefined, category: filters.category || undefined, page: filters.page > 1 ? filters.page : undefined },
      signal,
    })).data,
    placeholderData: keepPreviousData,
  });
}

/** One folder's own documents (the explorer's file list): asked for by its EncryptedId, cached by its stable key. */
export function useAssessmentFolderFiles(folder: { id: string; key: string } | null) {
  return useQuery({
    queryKey: queryKeys.admin.assessmentFolder(folder?.key ?? ''),
    enabled: folder !== null,
    queryFn: async ({ signal }) => (await api.get<{ data: AssessmentDocument[] }>(apiUrl(CATEGORIES, folder?.id ?? '', 'files'), { signal })).data.data,
  });
}

/** Creates a category, or renames / moves the category `id`. */
export function useSaveAssessmentCategory() {
  return useApiMutation({
    mutationFn: async ({ id, fields }: { id: string | null; fields: AssessmentCategoryFields }) => (id
      ? (await api.put<Updated>(apiUrl(CATEGORIES, id), fields)).data
      : (await api.post<Created>(CATEGORIES, fields)).data),
    invalidates: refreshArea,
    success: (variables) => (variables.id ? t('admin.assessment_dictionary.category_saved') : t('admin.assessment_dictionary.category_created')),
    failure: t('admin.assessment_dictionary.category_not_saved'),
    form: true,
  });
}

/** Saves sibling categories in this order. */
export function useReorderAssessmentCategories() {
  return useApiMutation({
    mutationFn: async (ids: string[]) => (await api.post<Updated>(`${CATEGORIES}/reorder`, { ids })).data,
    invalidates: refreshArea,
    success: t('admin.assessment_dictionary.order_saved'),
    failure: t('admin.assessment_dictionary.order_not_saved'),
  });
}

export function useDeleteAssessmentCategory() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(apiUrl(CATEGORIES, id))).data,
    invalidates: refreshArea,
    success: t('admin.assessment_dictionary.category_deleted'),
    failure: t('admin.assessment_dictionary.category_not_deleted'),
  });
}

/** Uploads a document, or edits the document `id` (a `file` replaces it). Reports upload progress 0–100. */
export function useSaveAssessmentDocument() {
  return useApiMutation({
    mutationFn: async ({ id, fields, onProgress }: { id: string | null; fields: AssessmentDocumentFields; onProgress?: (percent: number) => void }) => {
      const body = toFormData({
        category_id: fields.category_id,
        title: fields.title,
        description: fields.description,
        sort_order: fields.sort_order,
        file: fields.file,
      });
      const config = {
        onUploadProgress: (event: { loaded: number; total?: number }) => {
          if (!event.total) return;
          onProgress?.(Math.round((event.loaded / event.total) * 100));
        },
      };

      return id
        ? (await api.post<Updated>(apiUrl(FILES, id), body, config)).data
        : (await api.post<Created>(FILES, body, config)).data;
    },
    invalidates: refreshArea,
    success: (variables) => (variables.id ? t('admin.assessment_dictionary.file_saved') : t('admin.assessment_dictionary.file_uploaded')),
    failure: t('admin.assessment_dictionary.file_not_saved'),
    form: true,
  });
}

export function useDeleteAssessmentDocument() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(apiUrl(FILES, id))).data,
    invalidates: refreshArea,
    success: t('admin.assessment_dictionary.file_deleted'),
    failure: t('admin.assessment_dictionary.file_not_deleted'),
  });
}

/** A five-minute link to the document; `inline` opens a PDF or image in the tab. */
export function useAssessmentDocumentUrl() {
  return useDocumentUrl(
    async ({ id, inline }: { id: string; inline: boolean }) =>
      (await api.get<{ data: { url: string } }>(apiUrl(FILES, id, 'url'), { params: { inline: inline ? 1 : undefined } })).data.data.url,
    t('admin.assessment_dictionary.could_not_open_file'),
  );
}

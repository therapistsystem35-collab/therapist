import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, NamedOption, RangePageMeta, Updated } from '../types';

/**
 * Admin blog: /api/admin/blog-categories/* and /api/admin/blog-posts/* (AdminBlogCategoryController,
 * AdminBlogPostController; Resources in app/Http/Resources/Admin/Blog). Every write refreshes the whole area.
 */

export type BlogCategory = {
  id: string;
  name_en: string;
  name_ar: string;
  slug: string;
  description_en: string | null;
  description_ar: string | null;
  is_active: boolean;
  sort_order: number;
  posts_count: number;
};

export type BlogCategoryList = { data: BlogCategory[]; meta: { arabic_enabled: boolean } };

export type BlogCategoryDetail = {
  data: BlogCategory;
  meta: { arabic_enabled: boolean; delete_blocked: boolean; delete_message: string };
};

export type BlogCategoryFields = {
  name_en: string;
  name_ar: string;
  description_en: string;
  description_ar: string;
  is_active: boolean;
  sort_order: number;
};

export type BlogPostRow = {
  id: string;
  title: string;
  locale: string;
  category: string;
  status: string;
  published_at: string | null;
  updated_at: string | null;
  updated_exact: string | null;
  thumbnail: string | null;
  view_url: string | null;
  preview_url: string;
};

export type BlogChecklistItem = { key: string; label: string };

/** The limits the editor's counters show; the server sends them with the options. */
export type BlogPostLimits = {
  excerpt: { min: number; max: number };
  summary: { min: number; max: number };
  alt: { max: number };
  meta_title: { max: number };
  meta_description: { max: number; max_length: number };
};

export type BlogPostOptions = {
  arabic_enabled: boolean;
  categories: NamedOption[];
  checklist: BlogChecklistItem[];
  host: string;
  limits: BlogPostLimits;
  media_template: string;
};

export type BlogPostList = { data: BlogPostRow[]; meta: RangePageMeta; blog_url: string; options: BlogPostOptions };

export type BlogPostFilters = { search: string; status: string; locale: string; category: string; page: number };

export type BlogFaq = { question: string; answer: string };

/** An inline image of the editor; `file` is a picked upload that is not saved yet. */
export type BlogInlineImage = { id?: string; uuid: string; alt: string; preview?: string | null; file?: File | null };

/** The editor's form state (BlogPostFormResource); `id` is missing until the first save. */
export type BlogPostFields = {
  id?: string;
  uuid: string;
  translation_group_id: string;
  locale: string;
  blog_category_id: string;
  title: string;
  slug: string;
  slug_locked: boolean;
  excerpt: string;
  summary: string;
  body: string;
  faqs: BlogFaq[];
  reviewer_name: string;
  reviewer_credentials: string;
  meta_title: string;
  meta_description: string;
  hide_from_search: boolean;
  status: 'Draft' | 'Published';
  published_at: string | null;
  content_updated_at: string | null;
  featured_existing: boolean;
  featured_alt: string;
  featured_url: string | null;
  inline_images: BlogInlineImage[];
  view_url: string | null;
  preview_url: string | null;
};

export type BlogPostDetail = { data: BlogPostFields; options: BlogPostOptions };

/** `draft` and `publish` from a draft; `save` updates a published post. */
export type BlogPostIntent = 'draft' | 'publish' | 'save';

export type SaveBlogPostVariables = {
  intent: BlogPostIntent;
  fields: BlogPostFields;
  featuredFile: File | null;
  replacing: boolean;
};

export type BlogArticleImport = { values: Record<string, unknown>; filled: string[] };

const CATEGORIES = '/admin/blog-categories';
const POSTS = '/admin/blog-posts';
const categoryUrl = (id: string) => apiUrl(CATEGORIES, id);
const postUrl = (id: string) => apiUrl(POSTS, id);
const refreshArea = [queryKeys.admin.blogRoot] as const;

export function useBlogCategories(search: string, enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.blogCategories(search),
    enabled,
    queryFn: async () => (await api.get<BlogCategoryList>(CATEGORIES, { params: { search: search || undefined } })).data,
    placeholderData: keepPreviousData,
  });
}

export function useBlogCategory(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.blogCategory(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<BlogCategoryDetail>(categoryUrl(id))).data,
  });
}

/** Creates a category, or updates the category `id` when there is one. */
export function useSaveBlogCategory(id: string) {
  return useApiMutation({
    mutationFn: async (fields: BlogCategoryFields) => (id
      ? (await api.put<Updated>(categoryUrl(id), fields)).data
      : (await api.post<Created>(CATEGORIES, fields)).data),
    invalidates: refreshArea,
    success: id ? t('admin.blog_categories.category_saved') : t('admin.blog_categories.category_created'),
    failure: t('admin.blog_categories.save_failed'),
    form: true,
  });
}

/**
 * Creates a category from the post editor. It refreshes only the category list and the new-post options, so a post
 * that is open for editing keeps what was typed (the caller adds the answer's category to its own picker).
 */
export function useCreateBlogCategoryInline() {
  return useApiMutation({
    mutationFn: async (fields: BlogCategoryFields) => (await api.post<Created>(CATEGORIES, fields)).data,
    invalidates: [['admin', 'blog', 'categories'], queryKeys.admin.blogPostOptions],
    success: t('admin.blog_categories.category_created'),
    failure: t('admin.blog_categories.save_failed'),
    form: true,
  });
}

export function useSetBlogCategoryActive() {
  return useApiMutation({
    mutationFn: async ({ id, active }: { id: string; active: boolean }) =>
      (await api.patch<{ data: { is_active: boolean } }>(`${categoryUrl(id)}/active`, { is_active: active })).data,
    invalidates: refreshArea,
    success: t('admin.blog_categories.category_saved'),
    failure: t('admin.blog_categories.could_not_update_the_category'),
  });
}

/** Saves the categories in this order; the position becomes their sort order. */
export function useReorderBlogCategories() {
  return useApiMutation({
    mutationFn: async (ids: string[]) => (await api.post<Updated>(`${CATEGORIES}/reorder`, { ids })).data,
    invalidates: refreshArea,
    success: t('admin.blog_categories.order_saved'),
    failure: t('admin.blog_categories.could_not_save_the_order'),
  });
}

/** A category that still has posts answers 422 on `category`; the failure toast shows that message. */
export function useDeleteBlogCategory() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(categoryUrl(id))).data,
    invalidates: refreshArea,
    success: t('admin.blog_categories.category_deleted'),
    failure: t('admin.blog_categories.category_not_deleted'),
  });
}

export function useBlogPosts(filters: BlogPostFilters) {
  return useQuery({
    queryKey: queryKeys.admin.blogPosts(filters),
    queryFn: async () => (await api.get<BlogPostList>(POSTS, {
      params: {
        search: filters.search || undefined,
        status: filters.status || undefined,
        locale: filters.locale || undefined,
        category: filters.category || undefined,
        page: filters.page,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

/** The editor options for a new post (the list answer carries them). */
export function useBlogPostOptions(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.blogPostOptions,
    enabled,
    queryFn: async () => (await api.get<BlogPostList>(POSTS, { params: { page: 1 } })).data.options,
  });
}

export function useBlogPost(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.blogPost(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<BlogPostDetail>(postUrl(id))).data,
  });
}

/** Creates the post (answers its id) or saves the post `id`; files go as multipart next to the `data.*` fields. */
export function useSaveBlogPost(id: string) {
  return useApiMutation({
    mutationFn: async (variables: SaveBlogPostVariables) => {
      const body = postFormData(variables);
      return id ? (await api.post<Updated>(postUrl(id), body)).data : (await api.post<Created>(POSTS, body)).data;
    },
    invalidates: refreshArea,
    success: ({ intent }) => {
      if (intent === 'publish') return t('admin.blog_post_form.post_published');
      return intent === 'save' ? t('admin.blog_post_form.post_updated') : t('admin.blog_post_form.draft_saved');
    },
    failure: t('admin.blog_post_form.save_failed'),
    form: true,
  });
}

export function useUnpublishBlogPost(id: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<Updated>(`${postUrl(id)}/unpublish`)).data,
    invalidates: refreshArea,
    success: t('admin.blog_post_form.post_returned_to_draft'),
    failure: t('admin.blog_post_form.could_not_unpublish_the_post'),
  });
}

export function useDeleteBlogPost(id: string) {
  return useApiMutation({
    mutationFn: async () => (await api.delete<Deleted>(postUrl(id))).data,
    invalidates: refreshArea,
    success: t('admin.blog_post_form.post_deleted'),
    failure: t('admin.blog_post_form.could_not_delete_the_post'),
  });
}

/** Parses Markdown with front matter into form values; nothing is saved. A bad article answers 422 on `markdown`. */
export function useImportBlogArticle() {
  return useApiMutation({
    mutationFn: async (markdown: string) => (await api.post<{ data: BlogArticleImport }>(`${POSTS}/import`, { markdown })).data.data,
    success: t('admin.blog_post_form.article_added_to_the_form'),
    failure: t('admin.blog_post_form.could_not_read_the_article'),
    form: true,
  });
}

function postFormData({ intent, fields, featuredFile, replacing }: SaveBlogPostVariables): FormData {
  const inlineFiles = Object.fromEntries(
    fields.inline_images.flatMap((item) => (item.file ? [[item.uuid, item.file]] : [])),
  );

  return toFormData({
    intent,
    data: {
      title: fields.title,
      body: fields.body,
      blog_category_id: fields.blog_category_id,
      slug: fields.slug,
      excerpt: fields.excerpt,
      summary: fields.summary,
      faqs: fields.faqs,
      locale: fields.locale,
      meta_title: fields.meta_title,
      meta_description: fields.meta_description,
      hide_from_search: fields.hide_from_search,
      reviewer_name: fields.reviewer_name,
      reviewer_credentials: fields.reviewer_credentials,
      uuid: fields.uuid || undefined,
      translation_group_id: fields.translation_group_id || undefined,
      featured_alt: fields.featured_alt,
      featured_existing: fields.featured_existing && !replacing,
      inline_images: fields.inline_images.map((item) => ({ id: item.id, uuid: item.uuid, alt: item.alt })),
    },
    featured_image: featuredFile,
    inline_files: inlineFiles,
  });
}

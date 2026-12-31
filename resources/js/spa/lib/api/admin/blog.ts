import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api, LONG_REQUEST_TIMEOUT_MS } from '../client';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, RangePageMeta, Updated } from '../types';
import type { BlogAuthorData, BlogCategoryData, BlogPostFormOptionsData, BlogPostRowData, KeyLabelData } from '../generated/api';

/**
 * Admin blog: /api/admin/blog-categories/*, /api/admin/blog-posts/* and /api/admin/blog-authors/* (AdminBlogCategoryController,
 * AdminBlogPostController, AdminBlogAuthorController; Resources in app/Http/Resources/Admin/Blog). Every write refreshes the whole area.
 */

export type BlogCategory = BlogCategoryData;

export type BlogCategoryList = { data: BlogCategory[]; meta: { arabic_enabled: boolean } };

export type BlogCategoryDetail = {
  data: BlogCategory;
  meta: { arabic_enabled: boolean; delete_blocked: boolean; delete_message: string };
};

export type BlogCategoryFields = {
  name_en: string;
  name_ar: string;
  /** Optional: an empty French name reads the English one on the site. */
  name_fr?: string;
  description_en: string;
  description_ar: string;
  description_fr?: string;
  meta_title?: string;
  meta_description?: string;
  is_active: boolean;
  sort_order: number;
};

/** A public blog author (BlogAuthorResource): the expert posts are credited to. */
export type BlogAuthor = BlogAuthorData;

export type BlogAuthorList = { data: BlogAuthor[]; meta: { arabic_enabled: boolean } };

export type BlogAuthorDetail = { data: BlogAuthor; meta: { arabic_enabled: boolean } };

/** The author form; `photo` is a newly picked file, `remove_photo` drops the saved one. */
export type BlogAuthorFields = {
  name: string;
  slug: string;
  job_title: string;
  credentials: string;
  bio_en: string;
  bio_ar: string;
  bio_fr?: string;
  linkedin_url: string;
  is_active: boolean;
  photo: File | null;
  remove_photo: boolean;
};

export type BlogPostRow = BlogPostRowData;

export type BlogChecklistItem = KeyLabelData;

/** The limits the editor's counters show; the server sends them with the options. */
export type BlogPostLimits = {
  excerpt: { min: number; max: number };
  tldr: { min: number; max: number };
  alt: { max: number };
  caption: { max: number };
  related: { max: number };
  meta_title: { max: number };
  meta_description: { max: number; max_length: number };
};

/** `related_posts[].url` is the public address of a published post (null for a draft), for resolving internal links. */
export type BlogPostOptions = Omit<BlogPostFormOptionsData, 'limits'> & { limits: BlogPostLimits };

export type BlogPostList = { data: BlogPostRow[]; meta: RangePageMeta; blog_url: string; options: BlogPostOptions };

export type BlogPostFilters = { search: string; status: string; locale: string; category: string; page: number };

export type BlogFaq = { question: string; answer: string };

/** The languages a post may be written in (BlogLocale::CONTENT), English first. */
export const BLOG_LANGUAGES = ['en', 'ar', 'fr'] as const;

export type BlogLanguage = (typeof BLOG_LANGUAGES)[number];

/** One language of the post (BlogPostTextFormData); every field empty when the post is not written in it. */
export type BlogPostText = {
  title: string;
  slug: string;
  excerpt: string;
  tldr: string;
  body: string;
  faqs: BlogFaq[];
  meta_title: string;
  meta_description: string;
  primary_keyword: string;
  /** True once the language is published: a slug change then keeps the old URL as a 301 redirect. */
  slug_redirects: boolean;
  /** The language's public address while the post is published. */
  view_url: string | null;
};

export const EMPTY_POST_TEXT: BlogPostText = {
  title: '', slug: '', excerpt: '', tldr: '', body: '', faqs: [], meta_title: '', meta_description: '', primary_keyword: '', slug_redirects: false, view_url: null,
};

/** A language counts as written once its title or body is filled (the server then needs both). */
export const isWritten = (text: BlogPostText | undefined) => text !== undefined && (text.title.trim() !== '' || text.body.trim() !== '');

/** An inline image of the editor; `file` is a picked upload that is not saved yet. */
export type BlogInlineImage = { id?: string; uuid: string; alt: string; caption?: string; preview?: string | null; file?: File | null };

/**
 * The editor's form state (BlogPostFormData); `id` is missing until the first save. The text a reader sees is per language
 * in `translations`; everything else is shared by every language.
 */
export type BlogPostFields = {
  id?: string;
  uuid: string;
  blog_category_id: string;
  translations: Record<BlogLanguage, BlogPostText>;
  blog_author_id: string;
  reviewer_name: string;
  reviewer_credentials: string;
  /** Y-m-d */
  reviewed_at: string;
  canonical_url: string;
  related_post_ids: string[];
  trashed: boolean;
  hide_from_search: boolean;
  status: 'Draft' | 'Published';
  published_at: string | null;
  content_updated_at: string | null;
  featured_existing: boolean;
  featured_alt: string;
  featured_caption: string;
  featured_url: string | null;
  inline_images: BlogInlineImage[];
  /** Add `?lang=xx` to preview one language. */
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
const AUTHORS = '/admin/blog-authors';
const categoryUrl = (id: string) => apiUrl(CATEGORIES, id);
const authorUrl = (id: string) => apiUrl(AUTHORS, id);
const postUrl = (id: string) => apiUrl(POSTS, id);
const refreshArea = [queryKeys.admin.blogRoot] as const;

export function useBlogCategories(search: string, enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.blogCategories(search),
    enabled,
    queryFn: async ({ signal }) => (await api.get<BlogCategoryList>(CATEGORIES, { params: { search: search || undefined }, signal })).data,
    placeholderData: keepPreviousData,
  });
}

export function useBlogCategory(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.blogCategory(id),
    enabled: id !== '',
    queryFn: async ({ signal }) => (await api.get<BlogCategoryDetail>(categoryUrl(id), { signal })).data,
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

export function useBlogAuthors(search: string, enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.blogAuthors(search),
    enabled,
    queryFn: async ({ signal }) => (await api.get<BlogAuthorList>(AUTHORS, { params: { search: search || undefined }, signal })).data,
    placeholderData: keepPreviousData,
  });
}

export function useBlogAuthor(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.blogAuthor(id),
    enabled: id !== '',
    queryFn: async ({ signal }) => (await api.get<BlogAuthorDetail>(authorUrl(id), { signal })).data,
  });
}

/** Creates an author, or updates the author `id`; multipart so the photo can go along (POST for both). */
export function useSaveBlogAuthor(id: string) {
  return useApiMutation({
    mutationFn: async (fields: BlogAuthorFields) => {
      const body = toFormData({
        name: fields.name,
        slug: fields.slug,
        job_title: fields.job_title,
        credentials: fields.credentials,
        bio_en: fields.bio_en,
        bio_ar: fields.bio_ar,
        bio_fr: fields.bio_fr ?? '',
        linkedin_url: fields.linkedin_url,
        is_active: fields.is_active,
        remove_photo: fields.remove_photo,
        photo: fields.photo,
      });
      return id ? (await api.post<Updated>(authorUrl(id), body)).data : (await api.post<Created>(AUTHORS, body)).data;
    },
    invalidates: refreshArea,
    success: id ? t('admin.blog_authors.author_saved') : t('admin.blog_authors.author_created'),
    failure: t('admin.blog_authors.save_failed'),
    form: true,
  });
}

export function useSetBlogAuthorActive() {
  return useApiMutation({
    mutationFn: async ({ id, active }: { id: string; active: boolean }) =>
      (await api.patch<{ data: { is_active: boolean } }>(`${authorUrl(id)}/active`, { is_active: active })).data,
    invalidates: refreshArea,
    success: t('admin.blog_authors.author_saved'),
    failure: t('admin.blog_authors.could_not_update_the_author'),
  });
}

/** An author credited on posts answers 422 on `author`; the failure toast shows that message. */
export function useDeleteBlogAuthor() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(authorUrl(id))).data,
    invalidates: refreshArea,
    success: t('admin.blog_authors.author_deleted'),
    failure: t('admin.blog_authors.author_not_deleted'),
  });
}

export function useBlogPosts(filters: BlogPostFilters) {
  return useQuery({
    queryKey: queryKeys.admin.blogPosts(filters),
    queryFn: async ({ signal }) => (await api.get<BlogPostList>(POSTS, {
      params: {
        search: filters.search || undefined,
        status: filters.status || undefined,
        locale: filters.locale || undefined,
        category: filters.category || undefined,
        page: filters.page,
      },
      signal,
    })).data,
    placeholderData: keepPreviousData,
  });
}

/** The editor options for a new post (the list answer carries them). */
export function useBlogPostOptions(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.blogPostOptions,
    enabled,
    queryFn: async ({ signal }) => (await api.get<BlogPostList>(POSTS, { params: { page: 1 }, signal })).data.options,
  });
}

export function useBlogPost(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.blogPost(id),
    enabled: id !== '',
    queryFn: async ({ signal }) => (await api.get<BlogPostDetail>(postUrl(id), { signal })).data,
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

/** Brings a trashed post back as a draft. */
export function useRestoreBlogPost() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<Updated>(`${postUrl(id)}/restore`)).data,
    invalidates: refreshArea,
    success: t('admin.blog_posts.post_restored'),
    failure: t('admin.blog_posts.could_not_restore_the_post'),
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
    mutationFn: async (markdown: string) => (await api.post<{ data: BlogArticleImport }>(`${POSTS}/import`, { markdown }, { timeout: LONG_REQUEST_TIMEOUT_MS })).data.data,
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
      blog_category_id: fields.blog_category_id,
      translations: Object.fromEntries(BLOG_LANGUAGES.map((language) => {
        const text = fields.translations[language] ?? EMPTY_POST_TEXT;
        return [language, {
          title: text.title,
          body: text.body,
          slug: text.slug,
          excerpt: text.excerpt,
          tldr: text.tldr,
          faqs: text.faqs,
          meta_title: text.meta_title,
          meta_description: text.meta_description,
          primary_keyword: text.primary_keyword,
        }];
      })),
      blog_author_id: fields.blog_author_id,
      reviewed_at: fields.reviewed_at,
      canonical_url: fields.canonical_url,
      related_post_ids: fields.related_post_ids,
      featured_caption: fields.featured_caption,
      hide_from_search: fields.hide_from_search,
      reviewer_name: fields.reviewer_name,
      reviewer_credentials: fields.reviewer_credentials,
      uuid: fields.uuid || undefined,
      featured_alt: fields.featured_alt,
      featured_existing: fields.featured_existing && !replacing,
      inline_images: fields.inline_images.map((item) => ({ id: item.id, uuid: item.uuid, alt: item.alt, caption: item.caption ?? '' })),
    },
    featured_image: featuredFile,
    inline_files: inlineFiles,
  });
}

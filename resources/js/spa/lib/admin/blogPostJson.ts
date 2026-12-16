import { t } from '@/lib/i18n/t';
import type { BlogFaq, BlogInlineImage, BlogPostFields, BlogPostOptions } from '../api/admin/blog';
import type { NamedOption } from '../api/types';

/**
 * The blog editor's "JSON" tab: a post written by an AI (or by hand) as one JSON object. `blogJsonPrompt` is the
 * instruction to paste into the AI, `parseBlogJson` checks what came back and maps it onto the form's fields, and
 * `applyBlogJson` merges it into the form with the pictures picked next to it (files cannot travel inside JSON).
 *
 * Pictures inside the body are written `![alt](image:<key>)`, and each key is listed in `images`; applying swaps
 * the placeholder for the picture's real address once a file is attached to that key.
 */

/** Every key the JSON may carry. */
export const BLOG_JSON_KEYS = [
  'title', 'body', 'category', 'excerpt', 'tldr', 'slug', 'language', 'faqs',
  'meta_title', 'meta_description', 'primary_keyword', 'cover', 'images', 'related_posts',
] as const;

/** Decisions only the editor can make (who wrote and reviewed it, canonical, indexing): the JSON tab sets the author, the form the rest. */
export const BLOG_JSON_EDITOR_ONLY = [
  'author', 'reviewer_name', 'reviewer_credentials', 'reviewed_at', 'canonical_url', 'hide_from_search',
] as const;

export type BlogJsonIssue = { path: string; message: string; level: 'error' | 'warning' };

export type BlogJsonImage = { key: string; alt: string; caption: string };

/** An internal link the AI wrote as `[text](post:key)`; the editor picks the post it opens. */
export type BlogJsonLink = { key: string; text: string };

export type BlogJsonDraft = {
  fields: Partial<BlogPostFields>;
  images: BlogJsonImage[];
  links: BlogJsonLink[];
  /** True when the JSON describes the cover picture (its alt text), so the tab asks for the file. */
  wantsCover: boolean;
};

export type BlogJsonResult = { draft: BlogJsonDraft | null; issues: BlogJsonIssue[] };

const IMAGE_PLACEHOLDER = /!\[([^\]]*)]\(image:([A-Za-z0-9_-]+)\)/g;
const POST_LINK = /(?<!!)\[([^\]]+)]\(post:([^)\s]+)\)/g;
const KEY = /^[A-Za-z0-9_-]{1,40}$/;

const list = (options: NamedOption[], limit = 60) => (options.length === 0 ? t('admin.blog_post_json.none_yet') : options.slice(0, limit).map((option) => `"${option.name}"`).join(', '));
const slugList = (options: (NamedOption & { slug?: string })[]) => (options.length === 0 ? t('admin.blog_post_json.none_yet') : options.map((option) => `"${option.slug || option.name}"`).join(', '));

/** The instruction for the AI: the task, every field with its job, and what is required. */
export function blogJsonPrompt(options: BlogPostOptions | undefined, topic: string): string {
  const limits = options?.limits;

  return t('admin.blog_post_json.prompt', {
    topic: topic.trim() === '' ? t('admin.blog_post_json.topic_placeholder') : topic.trim(),
    categories: slugList(options?.categories ?? []),
    posts: list(options?.related_posts ?? [], 40),
    languages: options?.arabic_enabled ? '"en" or "ar"' : '"en"',
    excerpt_min: limits?.excerpt.min ?? 120,
    excerpt_max: limits?.excerpt.max ?? 160,
    tldr_min: limits?.tldr.min ?? 40,
    tldr_max: limits?.tldr.max ?? 60,
    meta_title_max: limits?.meta_title.max ?? 60,
    meta_description_max: limits?.meta_description.max ?? 155,
    alt_max: limits?.alt.max ?? 125,
    related_max: limits?.related.max ?? 6,
  });
}

/** An empty JSON skeleton with every key, for writing a post by hand. */
export function blogJsonTemplate(): string {
  return JSON.stringify({
    title: '',
    body: '## First section\n\nText…\n\n![Describe the picture](image:img1)\n\n## Second section\n\nText with an [internal link](post:short-topic-description).',
    category: '',
    excerpt: '',
    tldr: '',
    faqs: [{ question: '', answer: '' }],
    meta_title: '',
    meta_description: '',
    primary_keyword: '',
    slug: '',
    cover: { alt: '', caption: '' },
    images: [{ key: 'img1', alt: '', caption: '' }],
    related_posts: [],
  }, null, 2);
}

/** "Unexpected token } in JSON at position 120" → a message with the line and column. */
function syntaxIssue(text: string, error: unknown): BlogJsonIssue {
  const raw = error instanceof Error ? error.message : String(error);
  const position = /position (\d+)/.exec(raw);
  const lineColumn = /line (\d+) column (\d+)/.exec(raw);
  let where = '';
  if (lineColumn) {
    where = t('admin.blog_post_json.at_line', { line: lineColumn[1], column: lineColumn[2] });
  } else if (position) {
    const before = text.slice(0, Number(position[1]));
    const line = before.split('\n').length;
    const column = before.length - before.lastIndexOf('\n');
    where = t('admin.blog_post_json.at_line', { line, column });
  }

  return { path: '', level: 'error', message: `${t('admin.blog_post_json.not_valid_json')}${where}` };
}

/** AIs often wrap the answer in a ```json fence; take what is inside. */
export function stripFence(text: string): string {
  const fenced = /^\s*```(?:json)?\s*\n([\s\S]*?)\n?```\s*$/i.exec(text);

  return fenced ? fenced[1] : text;
}

const findOption = (options: (NamedOption & { slug?: string })[], name: string) => {
  const wanted = name.trim().toLowerCase();

  return options.find((option) => option.name.trim().toLowerCase() === wanted || option.slug === wanted || option.id === name);
};

/** Reads and checks the JSON, and maps it onto form fields. Errors block applying; warnings do not. */
export function parseBlogJson(text: string, options: BlogPostOptions | undefined): BlogJsonResult {
  const issues: BlogJsonIssue[] = [];
  const error = (path: string, message: string) => issues.push({ path, message, level: 'error' });
  const warning = (path: string, message: string) => issues.push({ path, message, level: 'warning' });

  if (text.trim() === '') {
    return { draft: null, issues: [] };
  }

  let data: unknown;
  try {
    data = JSON.parse(stripFence(text));
  } catch (exception) {
    return { draft: null, issues: [syntaxIssue(stripFence(text), exception)] };
  }
  if (typeof data !== 'object' || data === null || Array.isArray(data)) {
    return { draft: null, issues: [{ path: '', level: 'error', message: t('admin.blog_post_json.must_be_object') }] };
  }
  const json = data as Record<string, unknown>;

  for (const key of Object.keys(json)) {
    if ((BLOG_JSON_EDITOR_ONLY as readonly string[]).includes(key)) {
      warning(key, t('admin.blog_post_json.editor_only'));
    } else if (!(BLOG_JSON_KEYS as readonly string[]).includes(key)) {
      warning(key, t('admin.blog_post_json.unknown_key'));
    }
  }

  const fields: Partial<BlogPostFields> = {};
  const text_ = (key: string, { required = false, max }: { required?: boolean; max?: number } = {}): string | undefined => {
    const value = json[key];
    if (value === undefined || value === null || value === '') {
      if (required) error(key, t('admin.blog_post_json.required'));
      return undefined;
    }
    if (typeof value !== 'string') {
      error(key, t('admin.blog_post_json.must_be_text'));
      return undefined;
    }
    if (max !== undefined && value.length > max) {
      error(key, t('admin.blog_post_json.too_long', { max }));
    }
    return value.trim();
  };

  const title = text_('title', { required: true, max: 255 });
  if (title !== undefined) fields.title = title;
  const body = text_('body', { required: true });
  if (body !== undefined) fields.body = body;

  const plain: [keyof BlogPostFields, string, number | undefined][] = [
    ['excerpt', 'excerpt', undefined],
    ['tldr', 'tldr', 1000],
    ['meta_title', 'meta_title', 60],
    ['meta_description', 'meta_description', 320],
    ['primary_keyword', 'primary_keyword', 120],
  ];
  for (const [field, key, max] of plain) {
    const value = text_(key, { max });
    if (value !== undefined) (fields as Record<string, unknown>)[field] = value;
  }

  const slug = text_('slug', { max: 200 });
  if (slug !== undefined) {
    if (/^[A-Za-z0-9_-]+$/.test(slug)) fields.slug = slug.toLowerCase();
    else error('slug', t('admin.blog_post_json.slug_format'));
  }

  const language = text_('language');
  if (language !== undefined) {
    if (language === 'en' || (language === 'ar' && options?.arabic_enabled)) fields.locale = language;
    else error('language', t('admin.blog_post_json.language_format'));
  }

  const category = text_('category');
  if (category !== undefined) {
    const found = findOption(options?.categories ?? [], category);
    if (found) fields.blog_category_id = found.id;
    else error('category', t('admin.blog_post_json.unknown_category', { name: category }));
  }

  if (json.faqs !== undefined && json.faqs !== null) {
    if (!Array.isArray(json.faqs)) {
      error('faqs', t('admin.blog_post_json.must_be_list'));
    } else {
      const faqs: BlogFaq[] = [];
      json.faqs.forEach((item, index) => {
        const question = typeof item === 'object' && item !== null ? (item as Record<string, unknown>).question : undefined;
        const answer = typeof item === 'object' && item !== null ? (item as Record<string, unknown>).answer : undefined;
        if (typeof question !== 'string' || typeof answer !== 'string' || question.trim() === '' || answer.trim() === '') {
          if (question === '' && answer === '') return;
          error(`faqs[${index}]`, t('admin.blog_post_json.faq_shape'));
          return;
        }
        faqs.push({ question: question.trim(), answer: answer.trim() });
      });
      fields.faqs = faqs;
    }
  }

  if (json.related_posts !== undefined && json.related_posts !== null) {
    if (!Array.isArray(json.related_posts)) {
      error('related_posts', t('admin.blog_post_json.must_be_list'));
    } else {
      const ids: string[] = [];
      json.related_posts.forEach((item, index) => {
        const found = typeof item === 'string' ? findOption(options?.related_posts ?? [], item) : undefined;
        if (found && !ids.includes(found.id)) ids.push(found.id);
        else if (!found) warning(`related_posts[${index}]`, t('admin.blog_post_json.unknown_post'));
      });
      const max = options?.limits.related.max ?? 6;
      if (ids.length > max) warning('related_posts', t('admin.blog_post_json.too_many_related', { max }));
      fields.related_post_ids = ids.slice(0, max);
    }
  }

  let wantsCover = false;
  if (json.cover !== undefined && json.cover !== null) {
    const cover = json.cover as Record<string, unknown>;
    if (typeof cover !== 'object' || Array.isArray(cover)) {
      error('cover', t('admin.blog_post_json.cover_shape'));
    } else {
      if (typeof cover.alt === 'string' && cover.alt.trim() !== '') {
        fields.featured_alt = cover.alt.trim().slice(0, options?.limits.alt.max ?? 125);
        wantsCover = true;
      }
      if (typeof cover.caption === 'string') fields.featured_caption = cover.caption.trim();
    }
  }

  const images: BlogJsonImage[] = [];
  if (json.images !== undefined && json.images !== null) {
    if (!Array.isArray(json.images)) {
      error('images', t('admin.blog_post_json.must_be_list'));
    } else {
      json.images.forEach((item, index) => {
        const image = (typeof item === 'object' && item !== null ? item : {}) as Record<string, unknown>;
        const key = typeof image.key === 'string' ? image.key.trim() : '';
        const alt = typeof image.alt === 'string' ? image.alt.trim() : '';
        if (!KEY.test(key)) {
          error(`images[${index}].key`, t('admin.blog_post_json.image_key_format'));
          return;
        }
        if (images.some((known) => known.key === key)) {
          error(`images[${index}].key`, t('admin.blog_post_json.image_key_twice', { key }));
          return;
        }
        if (alt === '') {
          error(`images[${index}].alt`, t('admin.blog_post_json.image_alt_required'));
        }
        images.push({ key, alt: alt.slice(0, options?.limits.alt.max ?? 125), caption: typeof image.caption === 'string' ? image.caption.trim() : '' });
      });
    }
  }

  const used = new Set<string>();
  for (const match of (body ?? '').matchAll(IMAGE_PLACEHOLDER)) {
    used.add(match[2]);
    if (!images.some((image) => image.key === match[2])) {
      error('body', t('admin.blog_post_json.image_not_listed', { key: match[2] }));
    }
  }
  for (const image of images) {
    if (!used.has(image.key)) warning('images', t('admin.blog_post_json.image_not_used', { key: image.key }));
  }

  const links: BlogJsonLink[] = [];
  for (const match of (body ?? '').matchAll(POST_LINK)) {
    if (!links.some((link) => link.key === match[2])) links.push({ key: match[2], text: match[1] });
  }

  if (fields.blog_category_id === undefined && category === undefined) {
    warning('category', t('admin.blog_post_json.category_needed_to_publish'));
  }

  const hasErrors = issues.some((issue) => issue.level === 'error');

  return { draft: hasErrors ? null : { fields, images, links, wantsCover }, issues };
}

/** The keys of the pictures the draft still needs a file for. */
export function missingImageFiles(draft: BlogJsonDraft, files: Record<string, File | null | undefined>): string[] {
  return draft.images.filter((image) => !files[image.key]).map((image) => image.key);
}

/** What the editor chose in the JSON tab itself: the author, and the post each internal link opens ('' = plain text). */
export type BlogJsonChoices = { authorId?: string; links?: Record<string, string> };

/**
 * Merges the draft into the form. A new post gets its uuid here, because the pictures' addresses in the body contain
 * it; each `image:<key>` becomes a new inline picture with its file, and the placeholder becomes its address. Each
 * `[text](post:key)` becomes a link to the chosen post's address, or plain text when none was chosen.
 */
export function applyBlogJson(
  form: BlogPostFields,
  draft: BlogJsonDraft,
  files: Record<string, File | null | undefined>,
  mediaTemplate: string,
  newUuid: () => string = () => crypto.randomUUID(),
  choices: BlogJsonChoices = {},
): BlogPostFields {
  const postUuid = form.uuid || newUuid();
  const added: BlogInlineImage[] = draft.images.map((image) => ({ uuid: newUuid(), alt: image.alt, caption: image.caption, file: files[image.key] ?? null }));
  const urlFor = (key: string) => {
    const index = draft.images.findIndex((image) => image.key === key);
    return mediaTemplate.replace('POST_UUID', postUuid).replace('IMAGE_UUID', added[index].uuid);
  };
  const body = (draft.fields.body ?? form.body)
    .replace(IMAGE_PLACEHOLDER, (_whole, alt: string, key: string) => `![${alt.replace(/[\]\r\n]/g, '')}](${urlFor(key)})`)
    .replace(POST_LINK, (_whole, text: string, key: string) => {
      const url = choices.links?.[key] ?? '';
      return url === '' ? text : `[${text}](${url})`;
    });

  return {
    ...form,
    ...draft.fields,
    ...(choices.authorId !== undefined ? { blog_author_id: choices.authorId } : {}),
    uuid: postUuid,
    body,
    inline_images: [...form.inline_images, ...added],
  };
}

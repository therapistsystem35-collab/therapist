import { t } from '@/lib/i18n/t';
import {
  BLOG_LANGUAGES,
  EMPTY_POST_TEXT,
  type BlogFaq,
  type BlogInlineImage,
  type BlogLanguage,
  type BlogPostFields,
  type BlogPostOptions,
  type BlogPostText,
} from '../api/admin/blog';
import type { NamedOption } from '../api/types';

/**
 * The blog editor's "JSON" tab: a post written by an AI (or by hand) as one JSON object. `blogJsonPrompt` is the
 * instruction to paste into the AI, `parseBlogJson` checks what came back and maps it onto the form's fields, and
 * `applyBlogJson` merges it into the form with the pictures picked next to it (files cannot travel inside JSON).
 *
 * The JSON carries what every language shares at the top (`cover`, `images`, `related_posts`) and one object per
 * language (`en`, `ar`, `fr`) with that language's text. An older single-language answer (title and body at the top,
 * with an optional `language`) still reads, as that one language.
 *
 * Pictures inside a body are written `![alt](image:<key>)`, and each key is listed once in `images`; applying swaps
 * the placeholder for the picture's real address once a file is attached to that key. Every language uses the same keys.
 */

/** The keys one language's object may carry. */
export const BLOG_JSON_TEXT_KEYS = ['title', 'body', 'excerpt', 'tldr', 'slug', 'faqs', 'meta_title', 'meta_description', 'primary_keyword'] as const;

/** The keys the top of the JSON may carry: the shared ones and one object per language. */
export const BLOG_JSON_KEYS = ['cover', 'images', 'related_posts', ...BLOG_LANGUAGES] as const;

/** Decisions only the editor can make (category, who wrote and reviewed it, canonical, indexing): the JSON tab sets the category and author, the form the rest. */
export const BLOG_JSON_EDITOR_ONLY = [
  'category', 'author', 'reviewer_name', 'reviewer_credentials', 'reviewed_at', 'canonical_url', 'hide_from_search',
] as const;

export type BlogJsonIssue = { path: string; message: string; level: 'error' | 'warning' };

export type BlogJsonImage = { key: string; alt: string; caption: string };

/** An internal link the AI wrote as `[text](post:key)`; the editor picks the post it opens. */
export type BlogJsonLink = { key: string; text: string };

/** One language's text from the JSON: only the keys it carried. */
export type BlogJsonText = Partial<Pick<BlogPostText, (typeof BLOG_JSON_TEXT_KEYS)[number]>>;

export type BlogJsonDraft = {
  /** The languages the JSON is written in, in BLOG_LANGUAGES order. */
  texts: Partial<Record<BlogLanguage, BlogJsonText>>;
  /** What every language shares: cover alt and caption, related posts. */
  fields: Partial<Pick<BlogPostFields, 'featured_alt' | 'featured_caption' | 'related_post_ids'>>;
  images: BlogJsonImage[];
  links: BlogJsonLink[];
  /** True when the JSON describes the cover picture (its alt text), so the tab asks for the file. */
  wantsCover: boolean;
};

export type BlogJsonResult = { draft: BlogJsonDraft | null; issues: BlogJsonIssue[] };

const IMAGE_PLACEHOLDER = /!\[([^\]]*)]\(image:([A-Za-z0-9_-]+)\)/g;
const POST_LINK = /(?<!!)\[([^\]]+)]\(post:([^)\s]+)\)/g;
const KEY = /^[A-Za-z0-9_-]{1,40}$/;

const LANGUAGE_NAMES: Record<BlogLanguage, string> = { en: 'English', ar: 'Arabic', fr: 'French' };

const list = (options: NamedOption[], limit = 60) => (options.length === 0 ? t('admin.blog_post_json.none_yet') : options.slice(0, limit).map((option) => `"${option.name}"`).join(', '));

/** "English ("en"), Arabic ("ar") and French ("fr")". */
const languageList = (languages: BlogLanguage[]) => {
  const named = languages.map((language) => `${LANGUAGE_NAMES[language]} ("${language}")`);
  return named.length <= 1 ? (named[0] ?? '') : `${named.slice(0, -1).join(', ')} and ${named[named.length - 1]}`;
};

/** The instruction for the AI: the task, the languages to write, every field with its job, and what is required. */
export function blogJsonPrompt(options: BlogPostOptions | undefined, topic: string, languages: readonly BlogLanguage[] = BLOG_LANGUAGES): string {
  const limits = options?.limits;
  const chosen = BLOG_LANGUAGES.filter((language) => languages.includes(language));
  const wanted = chosen.length > 0 ? chosen : ['en' as const];

  return t('admin.blog_post_json.prompt', {
    topic: topic.trim() === '' ? t('admin.blog_post_json.topic_placeholder') : topic.trim(),
    posts: list(options?.related_posts ?? [], 40),
    languages: languageList(wanted),
    language_keys: wanted.map((language) => `"${language}"`).join(', '),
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
export function blogJsonTemplate(languages: readonly BlogLanguage[] = BLOG_LANGUAGES): string {
  const text = {
    title: '',
    body: '## First section\n\nText…\n\n![Describe the picture](image:img1)\n\n## Second section\n\nText with an [internal link](post:short-topic-description).',
    excerpt: '',
    tldr: '',
    faqs: [{ question: '', answer: '' }],
    meta_title: '',
    meta_description: '',
    primary_keyword: '',
    slug: '',
  };

  return JSON.stringify({
    cover: { alt: '', caption: '' },
    images: [{ key: 'img1', alt: '', caption: '' }],
    related_posts: [],
    ...Object.fromEntries(BLOG_LANGUAGES.filter((language) => languages.includes(language)).map((language) => [language, text])),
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

const isObject = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

type Report = (path: string, message: string) => void;

/** Reads one language's object; `prefix` is its path ("fr." or "" for an older single-language answer). */
function parseText(json: Record<string, unknown>, prefix: string, error: Report, warning: Report, checkKeys: boolean): BlogJsonText {
  const text: BlogJsonText = {};
  if (checkKeys) {
    for (const key of Object.keys(json)) {
      if (!(BLOG_JSON_TEXT_KEYS as readonly string[]).includes(key)) warning(`${prefix}${key}`, t('admin.blog_post_json.unknown_key'));
    }
  }

  const read = (key: string, { required = false, max }: { required?: boolean; max?: number } = {}): string | undefined => {
    const value = json[key];
    if (value === undefined || value === null || value === '') {
      if (required) error(`${prefix}${key}`, t('admin.blog_post_json.required'));
      return undefined;
    }
    if (typeof value !== 'string') {
      error(`${prefix}${key}`, t('admin.blog_post_json.must_be_text'));
      return undefined;
    }
    if (max !== undefined && value.length > max) {
      error(`${prefix}${key}`, t('admin.blog_post_json.too_long', { max }));
    }
    return value.trim();
  };

  const title = read('title', { required: true, max: 255 });
  if (title !== undefined) text.title = title;
  const body = read('body', { required: true });
  if (body !== undefined) text.body = body;

  const plain: [keyof BlogJsonText, number | undefined][] = [
    ['excerpt', undefined],
    ['tldr', 1000],
    ['meta_title', 60],
    ['meta_description', 320],
    ['primary_keyword', 120],
  ];
  for (const [key, max] of plain) {
    const value = read(key, { max });
    if (value !== undefined) (text as Record<string, unknown>)[key] = value;
  }

  const slug = read('slug', { max: 200 });
  if (slug !== undefined) {
    if (/^[A-Za-z0-9_-]+$/.test(slug)) text.slug = slug.toLowerCase();
    else error(`${prefix}slug`, t('admin.blog_post_json.slug_format'));
  }

  if (json.faqs !== undefined && json.faqs !== null) {
    if (!Array.isArray(json.faqs)) {
      error(`${prefix}faqs`, t('admin.blog_post_json.must_be_list'));
    } else {
      const faqs: BlogFaq[] = [];
      json.faqs.forEach((item, index) => {
        const question = isObject(item) ? item.question : undefined;
        const answer = isObject(item) ? item.answer : undefined;
        if (typeof question !== 'string' || typeof answer !== 'string' || question.trim() === '' || answer.trim() === '') {
          if (question === '' && answer === '') return;
          error(`${prefix}faqs[${index}]`, t('admin.blog_post_json.faq_shape'));
          return;
        }
        faqs.push({ question: question.trim(), answer: answer.trim() });
      });
      text.faqs = faqs;
    }
  }

  return text;
}

/** Reads and checks the JSON, and maps it onto form fields. Errors block applying; warnings do not. */
export function parseBlogJson(input: string, options: BlogPostOptions | undefined): BlogJsonResult {
  const issues: BlogJsonIssue[] = [];
  const error: Report = (path, message) => issues.push({ path, message, level: 'error' });
  const warning: Report = (path, message) => issues.push({ path, message, level: 'warning' });

  if (input.trim() === '') {
    return { draft: null, issues: [] };
  }

  let data: unknown;
  try {
    data = JSON.parse(stripFence(input));
  } catch (exception) {
    return { draft: null, issues: [syntaxIssue(stripFence(input), exception)] };
  }
  if (!isObject(data)) {
    return { draft: null, issues: [{ path: '', level: 'error', message: t('admin.blog_post_json.must_be_object') }] };
  }
  const json = data;
  const texts: Partial<Record<BlogLanguage, BlogJsonText>> = {};

  // An older single-language answer: the text at the top, `language` naming it.
  const flat = 'title' in json || 'body' in json;
  if (flat) {
    const language = typeof json.language === 'string' && json.language !== '' ? json.language : 'en';
    if (!(BLOG_LANGUAGES as readonly string[]).includes(language)) {
      error('language', t('admin.blog_post_json.language_format'));
    }
    texts[(BLOG_LANGUAGES as readonly string[]).includes(language) ? language as BlogLanguage : 'en'] = parseText(json, '', error, warning, false);
  }

  for (const key of Object.keys(json)) {
    if ((BLOG_JSON_EDITOR_ONLY as readonly string[]).includes(key)) {
      warning(key, t('admin.blog_post_json.editor_only'));
    } else if (!(BLOG_JSON_KEYS as readonly string[]).includes(key) && !(flat && ([...BLOG_JSON_TEXT_KEYS, 'language'] as readonly string[]).includes(key))) {
      warning(key, t('admin.blog_post_json.unknown_key'));
    }
  }

  for (const language of BLOG_LANGUAGES) {
    const value = json[language];
    if (value === undefined || value === null) continue;
    if (!isObject(value)) {
      error(language, t('admin.blog_post_json.language_shape'));
      continue;
    }
    texts[language] = parseText(value, `${language}.`, error, warning, true);
  }

  if (Object.keys(texts).length === 0) {
    error('', t('admin.blog_post_json.no_language'));
  }

  const fields: BlogJsonDraft['fields'] = {};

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
    if (!isObject(json.cover)) {
      error('cover', t('admin.blog_post_json.cover_shape'));
    } else {
      const cover = json.cover;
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
        const image = isObject(item) ? item : {};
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
  const links: BlogJsonLink[] = [];
  for (const language of BLOG_LANGUAGES) {
    const body = texts[language]?.body ?? '';
    const path = flat && json[language] === undefined ? 'body' : `${language}.body`;
    for (const match of body.matchAll(IMAGE_PLACEHOLDER)) {
      used.add(match[2]);
      if (!images.some((image) => image.key === match[2])) {
        error(path, t('admin.blog_post_json.image_not_listed', { key: match[2] }));
      }
    }
    for (const match of body.matchAll(POST_LINK)) {
      if (!links.some((link) => link.key === match[2])) links.push({ key: match[2], text: match[1] });
    }
  }
  for (const image of images) {
    if (!used.has(image.key)) warning('images', t('admin.blog_post_json.image_not_used', { key: image.key }));
  }

  const hasErrors = issues.some((issue) => issue.level === 'error');

  return { draft: hasErrors ? null : { texts, fields, images, links, wantsCover }, issues };
}

/** The keys of the pictures the draft still needs a file for. */
export function missingImageFiles(draft: BlogJsonDraft, files: Record<string, File | null | undefined>): string[] {
  return draft.images.filter((image) => !files[image.key]).map((image) => image.key);
}

/**
 * What the editor chose in the JSON tab itself: the category, the author, and the post each internal link opens
 * (its id; '' = plain text). `postUrls` is each linkable post's address by language (BlogRelatedOptionData::urls).
 */
export type BlogJsonChoices = {
  categoryId?: string;
  authorId?: string;
  links?: Record<string, string>;
  postUrls?: Record<string, Record<string, string>>;
};

/** The languages of the draft, in BLOG_LANGUAGES order. */
export const draftLanguages = (draft: BlogJsonDraft): BlogLanguage[] => BLOG_LANGUAGES.filter((language) => draft.texts[language] !== undefined);

/**
 * Merges the draft into the form. A new post gets its uuid here, because the pictures' addresses in the bodies contain
 * it; each listed picture becomes one new inline picture with its file, and every language's `image:<key>` becomes its
 * address. Each `[text](post:key)` becomes a link to the chosen post's address in that language, or plain text when
 * none was chosen. A language the JSON does not carry keeps its text.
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
  const linkFor = (key: string, language: BlogLanguage) => {
    const postId = choices.links?.[key] ?? '';
    return postId === '' ? '' : (choices.postUrls?.[postId]?.[language] ?? '');
  };

  const translations = { ...form.translations };
  for (const language of draftLanguages(draft)) {
    const text = draft.texts[language] ?? {};
    const current = form.translations[language] ?? EMPTY_POST_TEXT;
    const body = (text.body ?? current.body)
      .replace(IMAGE_PLACEHOLDER, (_whole, alt: string, key: string) => `![${alt.replace(/[\]\r\n]/g, '')}](${urlFor(key)})`)
      .replace(POST_LINK, (_whole, label: string, key: string) => {
        const url = linkFor(key, language);
        return url === '' ? label : `[${label}](${url})`;
      });
    translations[language] = { ...current, ...text, body };
  }

  return {
    ...form,
    ...draft.fields,
    ...(choices.categoryId !== undefined ? { blog_category_id: choices.categoryId } : {}),
    ...(choices.authorId !== undefined ? { blog_author_id: choices.authorId } : {}),
    uuid: postUuid,
    translations,
    inline_images: [...form.inline_images, ...added],
  };
}

import { describe, expect, it } from 'vitest';
import { EMPTY_POST_TEXT, type BlogPostFields, type BlogPostOptions } from '../api/admin/blog';
import { applyBlogJson, blogJsonPrompt, blogJsonTemplate, draftLanguages, missingImageFiles, parseBlogJson } from './blogPostJson';

const options: BlogPostOptions = {
  arabic_enabled: false,
  blog_locales: ['en'],
  categories: [{ id: 'c1', name: 'Knee', slug: 'knee-pain' }, { id: 'c2', name: 'Back pain', slug: 'back-pain' }],
  authors: [{ id: 'a1', name: 'Maya Haddad, PT' }],
  related_posts: [{
    id: 'p9',
    name: 'Desk stretches',
    url: 'https://theralink.test/en/blog/desk-stretches',
    urls: { en: 'https://theralink.test/en/blog/desk-stretches', ar: 'https://theralink.test/ar/blog/desk-stretches', fr: 'https://theralink.test/fr/blog/etirements-bureau' },
  }],
  checklist: [],
  host: 'theralink.test',
  limits: { excerpt: { min: 120, max: 160 }, tldr: { min: 40, max: 60 }, alt: { max: 125 }, caption: { max: 255 }, related: { max: 6 }, meta_title: { max: 60 }, meta_description: { max: 155, max_length: 320 } },
  media_template: 'https://theralink.test/media/blog/POST_UUID/IMAGE_UUID/hero.webp',
};

const form = {
  uuid: '',
  inline_images: [],
  featured_existing: false,
  translations: { en: { ...EMPTY_POST_TEXT, title: 'Old English', body: 'Old body' }, ar: EMPTY_POST_TEXT, fr: EMPTY_POST_TEXT },
} as unknown as BlogPostFields;

/** An older single-language answer: the text at the top. */
const valid = {
  title: 'Knee pain after running',
  body: '## Start\n\nWalk first, see [desk stretches](post:desk-stretching).\n\n![A runner stretching](image:stretch)\n\n## Then\n\nRun, and [rest](post:rest-days).',
  category: 'knee-pain',
  author: 'Maya Haddad',
  tldr: 'Walk first, then run.',
  faqs: [{ question: 'When can I run?', answer: 'When walking is pain free.' }],
  cover: { alt: 'A runner on a track', caption: 'Week one' },
  images: [{ key: 'stretch', alt: 'A runner stretching', caption: '' }],
  related_posts: ['Desk stretches', 'Unknown post'],
  reviewed_at: '2026-11-02',
};

/** The answer the prompt asks for: shared keys, then one object per language. */
const multilingual = {
  cover: { alt: 'A runner on a track', caption: '' },
  images: [{ key: 'stretch', alt: 'A runner stretching', caption: '' }],
  related_posts: ['Desk stretches'],
  en: { title: 'Knee pain after running', body: 'See [desk stretches](post:desk).\n\n![A runner stretching](image:stretch)', primary_keyword: 'knee pain running', slug: 'knee-pain-running' },
  ar: { title: 'ألم الركبة بعد الجري', body: 'راجع [تمارين المكتب](post:desk).\n\n![عداء يتمدد](image:stretch)' },
  fr: { title: 'Douleur au genou après la course', body: 'Voir [étirements](post:desk).\n\n![Un coureur qui s’étire](image:stretch)', faqs: [{ question: 'Quand courir ?', answer: 'Sans douleur à la marche.' }] },
};

describe('blog post JSON', () => {
  it('maps an older single-language answer onto English, resolving names to ids', () => {
    const { draft, issues } = parseBlogJson(JSON.stringify(valid), options);

    expect(issues.filter((issue) => issue.level === 'error')).toEqual([]);
    expect(issues.some((issue) => issue.path === 'related_posts[1]' && issue.level === 'warning')).toBe(true);
    // The category, the author and the review are the editor's: noted and ignored.
    expect(issues.filter((issue) => ['category', 'author', 'reviewed_at'].includes(issue.path)).map((issue) => issue.level)).toEqual(['warning', 'warning', 'warning']);
    expect(draftLanguages(draft!)).toEqual(['en']);
    expect(draft?.texts.en).toMatchObject({ title: 'Knee pain after running', tldr: 'Walk first, then run.' });
    expect(draft?.fields).toEqual({ related_post_ids: ['p9'], featured_alt: 'A runner on a track', featured_caption: 'Week one' });
    expect(draft?.links).toEqual([{ key: 'desk-stretching', text: 'desk stretches' }, { key: 'rest-days', text: 'rest' }]);
    expect(draft?.images).toEqual([{ key: 'stretch', alt: 'A runner stretching', caption: '' }]);
  });

  it('reads an older answer in the language it names', () => {
    const { draft } = parseBlogJson(JSON.stringify({ title: 'Douleur', body: 'Repos.', language: 'fr' }), options);
    expect(draftLanguages(draft!)).toEqual(['fr']);
    expect(parseBlogJson(JSON.stringify({ title: 'x', body: 'y', language: 'de' }), options).issues.map((issue) => issue.path)).toContain('language');
  });

  it('reads one object per language with the shared keys once', () => {
    const { draft, issues } = parseBlogJson(JSON.stringify(multilingual), options);

    expect(issues).toEqual([]);
    expect(draftLanguages(draft!)).toEqual(['en', 'ar', 'fr']);
    expect(draft?.texts.en).toEqual({ title: 'Knee pain after running', body: multilingual.en.body, primary_keyword: 'knee pain running', slug: 'knee-pain-running' });
    expect(draft?.texts.fr?.faqs).toEqual([{ question: 'Quand courir ?', answer: 'Sans douleur à la marche.' }]);
    // Each internal link key is listed once, whichever languages use it.
    expect(draft?.links).toEqual([{ key: 'desk', text: 'desk stretches' }]);
  });

  it('reports a language’s errors under its own path', () => {
    const paths = parseBlogJson(JSON.stringify({ en: { title: 'Fine', body: 'Fine.' }, fr: { body: 'Sans titre', slug: 'Pas bon!', extra: 1 }, ar: 'نص' }), options)
      .issues.map((issue) => `${issue.level}:${issue.path}`);

    expect(paths).toEqual(expect.arrayContaining(['error:fr.title', 'error:fr.slug', 'warning:fr.extra', 'error:ar']));
    expect(parseBlogJson(JSON.stringify({ cover: { alt: 'x' } }), options).issues.map((issue) => issue.message)).toContain('Add at least one language: an "en", "ar" or "fr" object with a "title" and a "body".');
  });

  it('accepts an answer wrapped in a ```json fence', () => {
    expect(parseBlogJson('```json\n' + JSON.stringify(valid) + '\n```', options).draft).not.toBeNull();
  });

  it('reports broken JSON and missing or unknown values as errors', () => {
    expect(parseBlogJson('{"title": "x",', options).issues[0].level).toBe('error');
    expect(parseBlogJson('[]', options).draft).toBeNull();

    const paths = parseBlogJson(JSON.stringify({ body: '![x](image:missing)', faqs: [{ question: 'Q' }], slug: 'Not a slug!' }), options)
      .issues.filter((issue) => issue.level === 'error').map((issue) => issue.path);
    expect(paths).toEqual(expect.arrayContaining(['title', 'faqs[0]', 'slug', 'body']));
    expect(parseBlogJson(JSON.stringify({ en: { title: 'x', body: '![x](image:missing)' } }), options).issues.map((issue) => issue.path)).toContain('en.body');
  });

  it('needs a file for every listed picture, then swaps the placeholders for their addresses', () => {
    const { draft } = parseBlogJson(JSON.stringify(valid), options);
    if (draft === null) throw new Error('expected a draft');
    const file = new File(['x'], 'stretch.jpg', { type: 'image/jpeg' });

    expect(missingImageFiles(draft, {})).toEqual(['stretch']);
    expect(missingImageFiles(draft, { stretch: file })).toEqual([]);

    let next = 0;
    const applied = applyBlogJson(form, draft, { stretch: file }, options.media_template, () => `uuid-${++next}`, {
      categoryId: 'c2',
      authorId: 'a1',
      links: { 'desk-stretching': 'p9' },
      postUrls: { p9: options.related_posts[0].urls },
    });
    const body = applied.translations.en.body;
    expect(applied.blog_author_id).toBe('a1');
    expect(applied.blog_category_id).toBe('c2');
    expect(body).toContain('see [desk stretches](https://theralink.test/en/blog/desk-stretches).');
    expect(body).toContain('Run, and rest.');
    expect(applied.uuid).toBe('uuid-1');
    expect(applied.inline_images).toEqual([{ uuid: 'uuid-2', alt: 'A runner stretching', caption: '', file }]);
    expect(body).toContain('![A runner stretching](https://theralink.test/media/blog/uuid-1/uuid-2/hero.webp)');
    expect(body).not.toContain('image:stretch');
  });

  it('applies every language with one picture per key and links in each language, keeping the languages it leaves out', () => {
    const { draft } = parseBlogJson(JSON.stringify({ ...multilingual, ar: undefined }), options);
    if (draft === null) throw new Error('expected a draft');
    const file = new File(['x'], 'stretch.jpg', { type: 'image/jpeg' });
    const withArabic = { ...form, translations: { ...form.translations, ar: { ...EMPTY_POST_TEXT, title: 'عنوان قديم', body: 'نص' } } };

    let next = 0;
    const applied = applyBlogJson(withArabic, draft, { stretch: file }, options.media_template, () => `uuid-${++next}`, {
      links: { desk: 'p9' },
      postUrls: { p9: options.related_posts[0].urls },
    });

    expect(applied.inline_images).toHaveLength(1);
    expect(applied.translations.en.title).toBe('Knee pain after running');
    expect(applied.translations.en.body).toBe('See [desk stretches](https://theralink.test/en/blog/desk-stretches).\n\n![A runner stretching](https://theralink.test/media/blog/uuid-1/uuid-2/hero.webp)');
    expect(applied.translations.fr.body).toBe('Voir [étirements](https://theralink.test/fr/blog/etirements-bureau).\n\n![Un coureur qui s’étire](https://theralink.test/media/blog/uuid-1/uuid-2/hero.webp)');
    expect(applied.translations.fr.faqs).toEqual([{ question: 'Quand courir ?', answer: 'Sans douleur à la marche.' }]);
    expect(applied.translations.ar).toBe(withArabic.translations.ar);
    expect(applied.featured_alt).toBe('A runner on a track');
  });

  it('builds a prompt for the languages picked, and a template that parses', () => {
    const prompt = blogJsonPrompt(options, 'Running after a knee injury');
    expect(prompt).toContain('Running after a knee injury');
    expect(prompt).toContain('Write the post in English ("en"), Arabic ("ar") and French ("fr").');
    expect(prompt).toContain('one object per language with the keys "en", "ar", "fr"');
    expect(prompt).not.toContain('"category"');
    expect(prompt).toContain('Do not write for patients.');
    expect(prompt).not.toContain('Maya Haddad');
    expect(prompt).not.toContain('reviewer_name');
    expect(blogJsonPrompt(options, 'x', ['fr'])).toContain('Write the post in French ("fr").');
    expect(blogJsonPrompt(options, 'x', [])).toContain('Write the post in English ("en").');

    const template = parseBlogJson(blogJsonTemplate(), options);
    expect(template.issues.some((issue) => issue.path === 'en.title')).toBe(true);
    expect(template.issues.some((issue) => issue.path === 'fr.title')).toBe(true);
    expect(Object.keys(JSON.parse(blogJsonTemplate(['en', 'fr'])))).toEqual(['cover', 'images', 'related_posts', 'en', 'fr']);
  });
});

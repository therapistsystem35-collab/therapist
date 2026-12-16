import { describe, expect, it } from 'vitest';
import type { BlogPostFields, BlogPostOptions } from '../api/admin/blog';
import { applyBlogJson, blogJsonPrompt, blogJsonTemplate, missingImageFiles, parseBlogJson } from './blogPostJson';

const options: BlogPostOptions = {
  arabic_enabled: false,
  categories: [{ id: 'c1', name: 'Knee', slug: 'knee-pain' }, { id: 'c2', name: 'Back pain', slug: 'back-pain' }],
  authors: [{ id: 'a1', name: 'Maya Haddad, PT' }],
  related_posts: [{ id: 'p9', name: 'Desk stretches', url: 'https://theralink.test/en/blog/desk-stretches' }],
  checklist: [],
  host: 'theralink.test',
  limits: { excerpt: { min: 120, max: 160 }, tldr: { min: 40, max: 60 }, alt: { max: 125 }, caption: { max: 255 }, related: { max: 6 }, meta_title: { max: 60 }, meta_description: { max: 155, max_length: 320 } },
  media_template: 'https://theralink.test/media/blog/POST_UUID/IMAGE_UUID/hero.webp',
};

const form = { uuid: '', body: '', inline_images: [], featured_existing: false } as unknown as BlogPostFields;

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

describe('blog post JSON', () => {
  it('maps a valid answer onto the form, resolving names to ids', () => {
    const { draft, issues } = parseBlogJson(JSON.stringify(valid), options);

    expect(issues.filter((issue) => issue.level === 'error')).toEqual([]);
    expect(issues.some((issue) => issue.path === 'related_posts[1]' && issue.level === 'warning')).toBe(true);
    // The category, the author and the review are the editor's: noted and ignored.
    expect(issues.filter((issue) => ['category', 'author', 'reviewed_at'].includes(issue.path)).map((issue) => issue.level)).toEqual(['warning', 'warning', 'warning']);
    expect(draft?.fields).toMatchObject({
      title: 'Knee pain after running',
      related_post_ids: ['p9'],
      featured_alt: 'A runner on a track',
      featured_caption: 'Week one',
    });
    expect(draft?.fields).not.toHaveProperty('blog_author_id');
    expect(draft?.fields).not.toHaveProperty('blog_category_id');
    expect(draft?.fields).not.toHaveProperty('reviewed_at');
    expect(draft?.links).toEqual([{ key: 'desk-stretching', text: 'desk stretches' }, { key: 'rest-days', text: 'rest' }]);
    expect(draft?.images).toEqual([{ key: 'stretch', alt: 'A runner stretching', caption: '' }]);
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
      links: { 'desk-stretching': 'https://theralink.test/en/blog/desk-stretches' },
    });
    expect(applied.blog_author_id).toBe('a1');
    expect(applied.blog_category_id).toBe('c2');
    expect(applied.body).toContain('see [desk stretches](https://theralink.test/en/blog/desk-stretches).');
    expect(applied.body).toContain('Run, and rest.');
    expect(applied.uuid).toBe('uuid-1');
    expect(applied.inline_images).toEqual([{ uuid: 'uuid-2', alt: 'A runner stretching', caption: '', file }]);
    expect(applied.body).toContain('![A runner stretching](https://theralink.test/media/blog/uuid-1/uuid-2/hero.webp)');
    expect(applied.body).not.toContain('image:stretch');
  });

  it('builds a prompt that lists the categories and authors, and a template that parses', () => {
    const prompt = blogJsonPrompt(options, 'Running after a knee injury');
    expect(prompt).toContain('Running after a knee injury');
    expect(prompt).not.toContain('"category"');
    expect(prompt).toContain('Do not write for patients.');
    expect(prompt).not.toContain('Maya Haddad');
    expect(prompt).not.toContain('reviewer_name');

    const template = parseBlogJson(blogJsonTemplate(), options);
    expect(template.issues.some((issue) => issue.path === 'title')).toBe(true);
  });
});

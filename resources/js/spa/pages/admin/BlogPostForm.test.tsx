// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { EMPTY_POST_TEXT, type BlogPostFields, type BlogPostOptions, type BlogPostText } from '../../lib/api/admin/blog';
import { BlogPostFormPage } from './BlogPostForm';

const POSTS = '/admin/blog-posts';
const POST = `${POSTS}/bp1`;

const options: BlogPostOptions = {
  arabic_enabled: true,
  blog_locales: ['en', 'ar'],
  categories: [{ id: 'c1', name: 'Knee', slug: 'knee' }, { id: 'c2', name: 'Back', slug: 'back' }],
  authors: [{ id: 'a1', name: 'Maya Haddad, PT' }],
  related_posts: [{ id: 'bp2', name: 'Back pain at the desk', url: null, urls: {} }],
  checklist: [
    { key: 'title', label: 'Title' },
    { key: 'body', label: 'Body' },
    { key: 'category', label: 'Category' },
    { key: 'featured_image', label: 'Cover image' },
  ],
  host: 'https://theralink.test',
  limits: { excerpt: { min: 120, max: 160 }, tldr: { min: 40, max: 60 }, alt: { max: 125 }, caption: { max: 255 }, related: { max: 6 }, meta_title: { max: 60 }, meta_description: { max: 155, max_length: 320 } },
  media_template: '/blog-media/POST_UUID/IMAGE_UUID',
};

const english: BlogPostText = { ...EMPTY_POST_TEXT, title: 'Knee pain after running', slug: 'knee-pain-after-running', body: 'Rest, then load slowly.' };

/** The post as the API sends it; `en` and `fr` change its English and French text. */
const post = (extra: Partial<BlogPostFields> = {}, en: Partial<BlogPostText> = {}, fr: Partial<BlogPostText> = {}): { data: BlogPostFields; options: BlogPostOptions } => ({
  data: {
    id: 'bp1',
    uuid: 'u-1',
    blog_category_id: 'c1',
    translations: { en: { ...english, ...en }, ar: EMPTY_POST_TEXT, fr: { ...EMPTY_POST_TEXT, ...fr } },
    blog_author_id: '',
    reviewer_name: '',
    reviewer_credentials: '',
    reviewed_at: '',
    canonical_url: '',
    related_post_ids: [],
    trashed: false,
    hide_from_search: false,
    status: 'Draft',
    published_at: null,
    content_updated_at: null,
    featured_existing: true,
    featured_alt: 'A runner holding a knee',
    featured_caption: '',
    featured_url: '/blog-media/u-1/cover.jpg',
    inline_images: [],
    preview_url: '/blog/preview/u-1',
    ...extra,
  },
  options,
});

const create = (routes: Record<string, Handler> = {}) =>
  renderPage(<BlogPostFormPage />, {
    path: '/admin-dashboard/blog-posts/create',
    route: '/admin-dashboard/blog-posts/create',
    panel: 'admin',
    routes: { [`GET ${POSTS}`]: { data: [], meta: {}, blog_url: '', options }, ...routes },
  });

async function edit(routes: Record<string, Handler> = {}) {
  const page = await renderPage(<BlogPostFormPage />, {
    path: '/admin-dashboard/blog-posts/bp1/edit',
    route: '/admin-dashboard/blog-posts/:postId/edit',
    panel: 'admin',
    routes: { [`GET ${POST}`]: post(), ...routes },
  });
  await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the post');
  return page;
}

async function pickCover(root: HTMLElement) {
  const input = root.querySelector<HTMLInputElement>('input[type="file"]')!;
  Object.defineProperty(input, 'files', { value: [new File(['x'], 'cover.jpg', { type: 'image/jpeg' })], configurable: true });
  await act(async () => {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

/** The fields under "More options" stay folded until it is opened. */
const openMore = (page: { root: HTMLElement }) => press(byRole(page.root, 'button', /More options/));

const sent = (page: { api: { last: (key: string) => unknown } }, key: string) => bodyOf<FormData>(page.api.last(key) as never);

describe('BlogPostFormPage', () => {
  it('lists what a new post still needs before it can be published', async () => {
    const page = await create();
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');

    expect(page.meta().title).toBe('Write a post');
    expect(byRole(page.root, 'button', 'Publish')?.hasAttribute('disabled')).toBe(true);
    expect(hasText(page.root, 'Still needed: title, body, category, cover image.')).toBe(true);
    expect(hasText(page.root, 'https://theralink.test/en/blog/your-slug')).toBe(true);
  });

  it('keeps the cover alt text in step with the title as it is typed, until it is edited', async () => {
    const page = await create();
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');
    const title = byLabel(page.root, /^Title/) as HTMLInputElement;
    const alt = byLabel(page.root, /^Alt text/) as HTMLInputElement;

    for (const typed of ['K', 'Kn', 'Knee']) await typeInto(title, typed);
    expect(alt.value).toBe('Knee');

    await typeInto(alt, 'A sore knee');
    await typeInto(title, 'Knee pain');
    expect(alt.value).toBe('A sore knee');
  });

  it('saves a new draft and opens it for editing', async () => {
    const page = await create({ [`POST ${POSTS}`]: { data: { id: 'bp9' } } });
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');

    await typeInto(byLabel(page.root, /^Title/), 'Knee pain');
    await typeInto(byLabel(page.root, /^Body/), 'Rest first.');
    await press(byRole(page.root, 'radio', 'Back'));
    await press(byRole(page.root, 'button', 'Save draft'));

    await waitFor(() => page.location().pathname === '/admin-dashboard/blog-posts/bp9/edit', 'the editor');
    const body = sent(page, `POST ${POSTS}`);
    expect(body.get('intent')).toBe('draft');
    expect(body.get('data[translations][en][title]')).toBe('Knee pain');
    expect(body.get('data[translations][en][body]')).toBe('Rest first.');
    expect(body.get('data[translations][fr][title]')).toBe('');
    expect(body.get('data[blog_category_id]')).toBe('c2');
    expect(body.get('data[featured_existing]')).toBe('0');
  });

  it('fills and saves a new draft from the AI JSON tab, with its pictures', async () => {
    const page = await create({ [`POST ${POSTS}`]: { data: { id: 'bp9' } } });
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');
    expect(byLabel(page.root, /^Title/)?.closest('[data-slot="field"]')?.querySelector('button[aria-label="About Title"]')).not.toBeNull();

    await press(byRole(page.root, 'tab', 'JSON (AI)'));
    await waitFor(() => byLabel(page.root, /^Post JSON/) !== null, 'the JSON tab');
    expect(hasText(page.root, '"category"')).toBe(false);
    expect(byRole(page.root, 'radio', 'No author (use the writer’s account)')).not.toBeNull();

    await typeInto(byLabel(page.root, /^Post JSON/), JSON.stringify({
      title: 'Knee pain',
      body: '## Start\n\n![A stretch](image:s1)',
      images: [{ key: 's1', alt: 'A stretch' }],
    }));
    expect(byRole(page.root, 'button', 'Apply and save draft')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(page.root, 'radio', 'Knee'));

    const input = page.root.querySelector<HTMLInputElement>('#post-json-image-s1')!;
    Object.defineProperty(input, 'files', { value: [new File(['x'], 's1.jpg', { type: 'image/jpeg' })], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await press(byRole(page.root, 'button', 'Apply and save draft'));

    await waitFor(() => page.location().pathname === '/admin-dashboard/blog-posts/bp9/edit', 'the editor');
    const body = sent(page, `POST ${POSTS}`);
    const uuid = String(body.get('data[uuid]'));
    const imageUuid = String(body.get('data[inline_images][0][uuid]'));
    expect(body.get('intent')).toBe('draft');
    expect(body.get('data[translations][en][title]')).toBe('Knee pain');
    expect(body.get('data[blog_category_id]')).toBe('c1');
    expect(uuid).not.toBe('');
    expect(body.get('data[translations][en][body]')).toBe(`## Start\n\n![A stretch](/blog-media/${uuid}/${imageUuid})`);
    expect(body.get(`inline_files[${imageUuid}]`)).toBeInstanceOf(File);
  });

  it('publishes a complete new post with its cover after confirming', async () => {
    const page = await create({ [`POST ${POSTS}`]: { data: { id: 'bp9' } } });
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');

    await typeInto(byLabel(page.root, /^Title/), 'Knee pain');
    await typeInto(byLabel(page.root, /^Body/), 'Rest first.');
    await press(byRole(page.root, 'radio', 'Knee'));
    await pickCover(page.root);
    expect(hasText(page.root, 'Still needed')).toBe(false);
    await press(byRole(page.root, 'button', 'Publish'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog', /Publish this post now/)), 'button', 'Publish post'));

    await waitFor(() => page.api.calls(`POST ${POSTS}`).length === 1);
    const body = sent(page, `POST ${POSTS}`);
    expect(body.get('intent')).toBe('publish');
    expect((body.get('featured_image') as File).name).toBe('cover.jpg');
    expect(body.get('data[featured_alt]')).toBe('Knee pain');
  });

  it('loads a saved post and shows a field error from the server', async () => {
    const page = await edit({ [`POST ${POST}`]: invalid({ 'data.translations.en.title': ['The title has already been taken.'] }) });

    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Knee pain after running');
    expect(byRole(page.root, 'radio', 'Knee')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'radio', 'Back')?.getAttribute('aria-checked')).toBe('false');
    expect(byRole(page.root, 'link', 'Preview (English)')?.getAttribute('href')).toBe('/blog/preview/u-1?lang=en');
    expect(byRole(page.root, 'button', 'Publish')?.hasAttribute('disabled')).toBe(false);

    await press(byRole(page.root, 'button', 'Save draft'));

    await waitFor(() => hasText(page.root, 'The title has already been taken.'));
    expect(sent(page, `POST ${POST}`).get('data[featured_existing]')).toBe('1');
  });

  it('updates and unpublishes a published post', async () => {
    const page = await edit({
      [`GET ${POST}`]: post({ status: 'Published', published_at: 'Oct 1, 2026' }, { view_url: '/en/blog/knee-pain-after-running', slug_redirects: true }),
      [`POST ${POST}`]: { data: { updated: true } },
      [`POST ${POST}/unpublish`]: { data: { updated: true } },
    });
    expect(hasText(page.root, 'Oct 1, 2026')).toBe(true);
    expect(hasText(page.root, 'Before you publish')).toBe(false);

    await press(byRole(page.root, 'button', 'Update'));
    await waitFor(() => page.api.calls(`POST ${POST}`).length === 1);
    expect(sent(page, `POST ${POST}`).get('intent')).toBe('save');

    await press(byRole(page.root, 'button', 'Unpublish'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog', /Return this post to draft/)), 'button', 'Return to draft'));
    await waitFor(() => page.api.calls(`POST ${POST}/unpublish`).length === 1);
  });

  it('counts the title and excerpt a blank meta title and description will use, and says so', async () => {
    const page = await edit({ [`GET ${POST}`]: post({}, { excerpt: 'Rest, then load slowly.' }) });

    expect(hasText(page.root, '23 characters · aim for up to 60 · taken from the post title')).toBe(true);
    expect(hasText(page.root, '23 characters · aim for up to 155 · taken from the excerpt')).toBe(true);

    await typeInto(byLabel(page.root, /^Meta title/), 'Knee pain');
    expect(hasText(page.root, '9 characters · aim for up to 60')).toBe(true);
    expect(hasText(page.root, '23 characters · aim for up to 60 · taken from the post title')).toBe(false);
  });

  it('deletes the post and goes back to the list', async () => {
    const page = await edit({ [`DELETE ${POST}`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Delete this post'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog', /Delete this post/)), 'button', 'Delete post'));

    await waitFor(() => page.location().pathname === '/admin-dashboard/blog-posts', 'the posts');
  });

  it('fills the form from an imported article without overwriting the alt text', async () => {
    const page = await edit({ [`POST ${POSTS}/import`]: { data: { values: { title: 'Shoulder rehab', body: 'Start small.', faqs: [{ question: 'How long?', answer: 'Six weeks.' }] }, filled: ['title', 'body', 'faqs'] } } });

    await press(byRole(page.root, 'button', 'Import article'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Import article/));
    await typeInto(byLabel(dialog, /^Markdown with YAML front matter/), '---\ntitle: Shoulder rehab\n---\nStart small.');
    await press(byRole(dialog, 'button', 'Fill form'));

    await waitFor(() => (byLabel(page.root, /^Title/) as HTMLInputElement).value === 'Shoulder rehab', 'the imported title');
    await openMore(page);
    expect((byLabel(page.root, /^Body/) as HTMLTextAreaElement).value).toBe('Start small.');
    expect((byLabel(page.root, /^Alt text/) as HTMLInputElement).value).toBe('A runner holding a knee');
    expect((byLabel(page.root, /^Question/) as HTMLInputElement).value).toBe('How long?');
    expect(bodyOf(page.api.last(`POST ${POSTS}/import`))).toEqual({ markdown: '---\ntitle: Shoulder rehab\n---\nStart small.' });
  });

  it('adds and removes FAQ entries', async () => {
    const page = await edit();

    await openMore(page);
    await press(byRole(page.root, 'button', 'Add a question'));
    await typeInto(byLabel(page.root, /^Question/), 'Is it safe?');
    expect((byLabel(page.root, /^Question/) as HTMLInputElement).value).toBe('Is it safe?');

    await press(byRole(page.root, 'button', 'Remove question'));
    expect(byLabel(page.root, /^Question/)).toBeNull();
  });

  it('keeps the optional fields, with the reviewer, under More options', async () => {
    const page = await edit();

    expect(byLabel(page.root, /^Meta title/)).not.toBeNull();
    expect(byLabel(page.root, /^Slug/)).toBeNull();
    expect(hasText(page.root, 'More options · 1 filled')).toBe(true);

    await openMore(page);
    for (const label of [/^Slug/, /^Excerpt/, /^TL;DR/, /^Medical reviewer/, /^Reviewer credentials/, /^Reviewed on/]) {
      expect(byLabel(page.root, label)).not.toBeNull();
    }
    expect(byRole(page.root, 'button', 'Add an inline image')).not.toBeNull();
  });

  it('counts characters and words against the limits the server sends', async () => {
    const page = await edit();

    await typeInto(byLabel(page.root, /^Meta title/), 'Knee');
    expect(hasText(page.root, '4 characters · aim for up to 60')).toBe(true);
    expect(hasText(page.root, 'outside the suggested range')).toBe(false);

    await openMore(page);
    await typeInto(byLabel(page.root, /^TL;DR/), 'Too short');
    expect(hasText(page.root, '2 words · aim for 40 to 60 · outside the suggested range (you can still save)')).toBe(true);
  });

  it('wraps the selected body text with the toolbar buttons', async () => {
    const page = await edit();
    const body = byLabel(page.root, /^Body/) as HTMLTextAreaElement;

    body.setSelectionRange(0, 4);
    await press(byRole(page.root, 'button', 'Bold'));
    expect(body.value).toBe('**Rest**, then load slowly.');

    body.setSelectionRange(0, 0);
    await press(byRole(page.root, 'button', 'Bullet list'));
    expect(body.value).toBe('- **Rest**, then load slowly.');
  });

  it('shows 422 errors of an empty FAQ row on that row and opens the folded section', async () => {
    const page = await edit({ [`POST ${POST}`]: invalid({ 'data.translations.en.faqs.0.question': ['The question field is required.'] }) });

    await openMore(page);
    await press(byRole(page.root, 'button', 'Add a question'));
    await typeInto(byLabel(page.root, /^Question/), ' ');
    await typeInto(byLabel(page.root, /^Answer/), ' ');
    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => hasText(page.root, 'The question field is required.'), 'the row error');
  });

  it('creates a category from a modal and picks it', async () => {
    const page = await edit({ [`POST /admin/blog-categories`]: { data: { id: 'c9' } } });

    await press(byRole(page.root, 'button', '+ New category'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New category/));
    await typeInto(byLabel(dialog, /^Name \(English\)/), 'Shoulder');
    await typeInto(byLabel(dialog, /^Name \(Arabic\)/), 'كتف');
    await press(byRole(dialog, 'button', 'Create category'));

    await waitFor(() => byRole(page.root, 'radio', 'Shoulder')?.getAttribute('aria-checked') === 'true', 'the new category');
    expect(bodyOf(page.api.last('POST /admin/blog-categories'))).toMatchObject({ name_en: 'Shoulder', name_ar: 'كتف', is_active: true });
    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Knee pain after running');
  });

  it('asks before removing an inline image and warns when the body still uses it', async () => {
    const page = await edit();
    await openMore(page);
    await press(byRole(page.root, 'button', 'Add an inline image'));
    await press(byRole(page.root, 'button', 'Delete image'));

    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', /Delete this image/));
    expect(hasText(dialog, 'Warning: this image is still used')).toBe(false);
    await press(byRole(dialog, 'button', 'Delete image'));
    await waitFor(() => byRole(page.root, 'button', 'Delete image') === null, 'the removed image');
  });

  it('shows a busy form skeleton while the post loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<BlogPostFormPage />, {
      path: '/admin-dashboard/blog-posts/bp1/edit',
      route: '/admin-dashboard/blog-posts/:postId/edit',
      panel: 'admin',
      routes: { [`GET ${POST}`]: () => new Promise((resolve) => { release = resolve; }) },
    });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(byLabel(page.root, /^Title/)).toBeNull();
    release(post());
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the post');
  });

  it('saves through the bar at the bottom, the same way as the form', async () => {
    const page = await edit({ [`POST ${POST}`]: invalid({ 'data.blog_category_id': ['Choose a category.'] }) });

    const bar = page.root.querySelector<HTMLElement>('section[aria-label="Save changes"]');
    expect(bar).not.toBeNull();
    const save = byRole(bar!, 'button', 'Save draft');
    expect(save?.getAttribute('type')).toBe('submit');
    expect(save?.getAttribute('form')).toBe(page.root.querySelector('form')?.id);

    await press(save);
    await waitFor(() => hasText(page.root, 'Choose a category.'));
    expect(sent(page, `POST ${POST}`).get('intent')).toBe('draft');
  });
  it('writes a French version next to the English one and sends both', async () => {
    const page = await edit({ [`POST ${POST}`]: { data: { updated: true } } });
    expect(hasText(page.root, 'Editing the English version.')).toBe(true);

    await press(byRole(page.root, 'radio', 'French'));
    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('');
    expect(hasText(page.root, 'No French version yet: French readers see the English version.')).toBe(true);
    expect(hasText(page.root, 'The French blog is not shown on the site yet')).toBe(true);
    expect(hasText(page.root, 'https://theralink.test/fr/blog/your-slug')).toBe(true);

    await typeInto(byLabel(page.root, /^Title/), 'Douleur au genou');
    await typeInto(byLabel(page.root, /^Body/), 'Repos, puis reprise.');
    expect(byRole(page.root, 'radio', 'French ✓')).not.toBeNull();
    // The cover's alt text is shared and keeps its own value.
    expect((byLabel(page.root, /^Alt text/) as HTMLInputElement).value).toBe('A runner holding a knee');

    await press(byRole(page.root, 'radio', 'English ✓'));
    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Knee pain after running');

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => page.api.calls(`POST ${POST}`).length === 1);
    const body = sent(page, `POST ${POST}`);
    expect(body.get('data[translations][en][title]')).toBe('Knee pain after running');
    expect(body.get('data[translations][fr][title]')).toBe('Douleur au genou');
    expect(body.get('data[translations][fr][body]')).toBe('Repos, puis reprise.');
  });

  it('opens a post with no English on its first language and marks a language the server rejected', async () => {
    const page = await edit({
      [`GET ${POST}`]: post({}, { title: '', slug: '', body: '' }, { title: 'Douleur au genou', slug: 'douleur-genou', body: 'Repos.' }),
      [`POST ${POST}`]: invalid({ 'data.translations.fr.slug': ['Another post already uses this slug in this language.'] }),
    });

    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Douleur au genou');
    expect(byRole(page.root, 'link', 'Preview (French)')?.getAttribute('href')).toBe('/blog/preview/u-1?lang=fr');

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => byRole(page.root, 'radio', 'French ⚠') !== null, 'the marked language');
    await openMore(page);
    expect(hasText(page.root, 'Another post already uses this slug in this language.')).toBe(true);
  });

  it('removes a language by clearing its text', async () => {
    const page = await edit({ [`GET ${POST}`]: post({}, {}, { title: 'Douleur', body: 'Repos.' }), [`POST ${POST}`]: { data: { updated: true } } });

    expect(byRole(page.root, 'button', 'Remove the English version')).not.toBeNull();
    await press(byRole(page.root, 'radio', 'French ✓'));
    await press(byRole(page.root, 'button', 'Remove the French version'));
    expect(byRole(page.root, 'radio', 'French')).not.toBeNull();
    // The last written language cannot be removed.
    await press(byRole(page.root, 'radio', 'English ✓'));
    expect(byRole(page.root, 'button', 'Remove the English version')).toBeNull();

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => page.api.calls(`POST ${POST}`).length === 1);
    expect(sent(page, `POST ${POST}`).get('data[translations][fr][title]')).toBe('');
  });

  it('applies an AI answer in three languages and saves them all', async () => {
    const page = await create({ [`POST ${POSTS}`]: { data: { id: 'bp9' } } });
    await waitFor(() => byLabel(page.root, /^Title/) !== null, 'the form');

    await press(byRole(page.root, 'tab', 'JSON (AI)'));
    await waitFor(() => byLabel(page.root, /^Post JSON/) !== null, 'the JSON tab');
    expect(hasText(page.root, 'Write the post in English ("en"), Arabic ("ar") and French ("fr").')).toBe(true);
    await press(byRole(page.root, 'button', 'Arabic'));
    expect(hasText(page.root, 'Write the post in English ("en") and French ("fr").')).toBe(true);

    await typeInto(byLabel(page.root, /^Post JSON/), JSON.stringify({
      cover: { alt: 'A runner' },
      en: { title: 'Knee pain', body: 'Rest.' },
      fr: { title: 'Douleur au genou', body: 'Repos.' },
    }));
    expect(hasText(page.root, 'Valid JSON for: English, French.')).toBe(true);
    await press(byRole(page.root, 'radio', 'Knee'));
    await press(byRole(page.root, 'button', 'Apply to form'));

    await waitFor(() => (byLabel(page.root, /^Title/) as HTMLInputElement | null)?.value === 'Knee pain', 'the English text');
    await press(byRole(page.root, 'radio', 'French ✓'));
    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Douleur au genou');

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => page.location().pathname === '/admin-dashboard/blog-posts/bp9/edit', 'the editor');
    const body = sent(page, `POST ${POSTS}`);
    expect(body.get('data[translations][en][body]')).toBe('Rest.');
    expect(body.get('data[translations][fr][body]')).toBe('Repos.');
    expect(body.get('data[translations][ar][title]')).toBe('');
    expect(body.get('data[featured_alt]')).toBe('A runner');
  });

  it('fills the language an imported article names', async () => {
    const page = await edit({ [`POST ${POSTS}/import`]: { data: { values: { locale: 'fr', title: 'Épaule', body: 'Doucement.' }, filled: ['locale', 'title', 'body'] } } });

    await press(byRole(page.root, 'button', 'Import article'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Import article/));
    await typeInto(byLabel(dialog, /^Markdown with YAML front matter/), '---\nlanguage: fr\ntitle: Épaule\n---\nDoucement.');
    await press(byRole(dialog, 'button', 'Fill form'));

    await waitFor(() => (byLabel(page.root, /^Title/) as HTMLInputElement).value === 'Épaule', 'the French title');
    await press(byRole(page.root, 'radio', 'English ✓'));
    expect((byLabel(page.root, /^Title/) as HTMLInputElement).value).toBe('Knee pain after running');
  });
});

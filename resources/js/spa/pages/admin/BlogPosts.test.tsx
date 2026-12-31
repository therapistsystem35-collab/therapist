// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BlogPostsPage } from './BlogPosts';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Blog posts: requests, the three links per row,
 * the filters and the states. Only the `act*` helpers know how a person reaches a row's links.
 */

const URL = '/admin-dashboard/blog-posts';
const LIST = 'GET /admin/blog-posts';

const post = (id: string, title: string, extra: Record<string, unknown> = {}) => ({
  id,
  title,
  languages: ['EN'],
  category: 'Rehab',
  status: 'Published',
  published_at: 'Jan 2, 2026',
  updated_at: '2 days ago',
  updated_exact: 'Jan 3, 2026 09:00',
  thumbnail: null,
  view_url: `https://site.test/blog/${id}`,
  preview_url: `https://app.test/preview/${id}`,
  ...extra,
});

function list(rows: unknown[], extra: { total?: number; lastPage?: number; arabic?: boolean; blogUrl?: string } = {}) {
  return {
    data: rows,
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: 1, last_page: extra.lastPage ?? 1, from: 1, to: rows.length },
    blog_url: extra.blogUrl ?? 'https://site.test/blog',
    options: { arabic_enabled: extra.arabic ?? true, categories: [{ id: 'c1', name: 'Rehab' }] },
  };
}

async function open(rows: unknown[] = [post('p1', 'Knee rehab basics')], extra = {}) {
  const page = await renderPage(<BlogPostsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra) } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

const anchorOf = (item: HTMLElement | null) => item?.closest('a') ?? item?.querySelector('a') ?? null;

/** How a person reaches a row's three links: the edit link, then the two that leave the app. */
async function actLinks(page: { root: HTMLElement }, title: string) {
  let edit = byRole(page.root, 'link', new RegExp(`^Edit(: ${title})?$`));
  let site = byRole(page.root, 'link', 'View on site');
  let preview = byRole(page.root, 'link', 'Preview');
  if (!site && !preview) {
    await key(byRole(page.root, 'button', `More actions for ${title}`), 'Enter');
    await waitFor(() => byRole(page.root, 'menuitem', 'Preview') ?? byRole(page.root, 'link', 'Preview'), 'the row menu');
    edit = edit ?? byRole(page.root, 'link', new RegExp(`^Edit(: ${title})?$`));
    site = byRole(page.root, 'link', 'View on site') ?? anchorOf(byRole(page.root, 'menuitem', 'View on site'));
    preview = byRole(page.root, 'link', 'Preview') ?? anchorOf(byRole(page.root, 'menuitem', 'Preview'));
  }
  return { edit, site, preview };
}

describe('admin blog posts', () => {
  it('asks for page one with no filters, and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toMatchObject({ page: 1 });
    expect(page.meta().title).toBe('Blog posts');
    expect(hasText(page.root, 'Knee rehab basics')).toBe(true);
    expect(hasText(page.root, 'Rehab')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('links each row to edit, to the live post and to the preview', async () => {
    const page = await open();

    const { edit, site, preview } = await actLinks(page, 'Knee rehab basics');
    expect(edit?.getAttribute('href')).toBe('/admin-dashboard/blog-posts/p1/edit');
    expect(site?.getAttribute('href')).toBe('https://site.test/blog/p1');
    expect(site?.getAttribute('target')).toBe('_blank');
    expect(preview?.getAttribute('href')).toBe('https://app.test/preview/p1');
    expect(preview?.getAttribute('target')).toBe('_blank');
  });

  it('offers no live link for a draft', async () => {
    const page = await open([post('p2', 'Draft one', { status: 'Draft', view_url: null })]);

    const { site, preview } = await actLinks(page, 'Draft one');
    expect(site).toBeNull();
    expect(preview?.getAttribute('href')).toBe('https://app.test/preview/p2');
  });

  it('links to the public blog and to the writer', async () => {
    const page = await open();

    expect(byRole(page.root, 'link', 'View blog')?.getAttribute('href')).toBe('https://site.test/blog');
    expect(byRole(page.root, 'link', 'Write a post')?.getAttribute('href')).toBe('/admin-dashboard/blog-posts/create');
  });

  it('filters by status, language and category, each starting at page one', async () => {
    const page = await open();

    await choose(byLabel(page.root, 'Status'), 'draft');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'draft', 'the status request');
    // Today the Language and Category choices vanish while a new answer loads; wait for them to come back.
    await waitFor(() => byLabel(page.root, 'Language'), 'the language filter');
    await choose(byLabel(page.root, 'Language'), 'ar');
    await waitFor(() => page.api.last(LIST)?.params?.locale === 'ar', 'the language request');
    // The category choices come with each answer, so wait for the list to settle before choosing one.
    await waitFor(() => byLabel(page.root, 'Category')?.querySelector('option[value="c1"]'), 'the category choices');
    await choose(byLabel(page.root, 'Category'), 'c1');
    await waitFor(() => page.api.last(LIST)?.params?.category === 'c1', 'the category request');
    expect(page.api.last(LIST)?.params).toMatchObject({ status: 'draft', locale: 'ar', category: 'c1', page: 1 });
  });

  it('always offers the language filter, French included, and shows each post\'s languages', async () => {
    const page = await open([post('p1', 'Knee rehab basics', { languages: ['EN', 'FR'] })], { arabic: false });

    const filter = byLabel(page.root, 'Language') as HTMLSelectElement | null;
    expect([...(filter?.options ?? [])].map((option) => option.value)).toEqual(['', 'en', 'ar', 'fr']);
    expect(hasText(page.root, 'EN · FR')).toBe(true);
  });

  it('searches after a pause', async () => {
    const page = await open();

    await typeInto(page.root.querySelector('input'), 'knee');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'knee', 'the search request');
  });

  it('shows different empty copy for none yet and for no match, with a first-post link only for none', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No blog posts yet')).toBe(true);
    expect(byRole(none.root, 'link', 'Write your first post')).not.toBeNull();

    await choose(byLabel(none.root, 'Status'), 'draft');
    await waitFor(() => hasText(none.root, 'No matching blog posts'), 'the no-match copy');
    expect(byRole(none.root, 'link', 'Write your first post')).toBeNull();
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<BlogPostsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No blog posts yet')).toBe(false);
    page.api.on(LIST, list([post('p1', 'Knee rehab basics')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Knee rehab basics'));
  });

  it('pages forward only when there is more than one page', async () => {
    const single = await open();
    expect(allByRole(single.root, 'button', /next/i)).toHaveLength(0);

    const many = await open([post('p1', 'Knee rehab basics')], { total: 40, lastPage: 2 });
    await press(byRole(many.root, 'button', /next/i));
    await waitFor(() => many.api.last(LIST)?.params?.page === 2, 'page two');
  });
});

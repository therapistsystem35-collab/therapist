// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byRole, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BlogCategoriesPage } from './BlogCategories';

/*
 * Characterisation test (UI standardization, Phase 7A) for the admin blog categories list: requests, the active
 * switch, the order buttons, the delete confirmation and the states. The form page has its own test file.
 */

const URL = '/admin-dashboard/blog-categories';
const LIST = 'GET /admin/blog-categories';

const category = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  name_en: name,
  name_ar: `${name} AR`,
  slug: name.toLowerCase(),
  description_en: null,
  description_ar: null,
  is_active: true,
  sort_order: 1,
  posts_count: 0,
  ...extra,
});

const list = (rows: unknown[], arabic = true) => ({ data: rows, meta: { arabic_enabled: arabic } });

const TWO = [category('c1', 'Rehab'), category('c2', 'Sport', { sort_order: 2, posts_count: 3 })];

async function open(rows: unknown[] = TWO, routes: Record<string, unknown> = {}, arabic = true) {
  const page = await renderPage(<BlogCategoriesPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, arabic), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person edits a category: a link to the form page. */
const actEdit = (page: { root: HTMLElement }, name: string) => byRole(page.root, 'link', new RegExp(`^Edit(: ${name})?$`));

/** How a person deletes a category: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, name: string) {
  // Before the redesign every row's button is just "Delete", so find it inside the row that holds the name.
  const row = Array.from(page.root.querySelectorAll('tr')).find((tr) => tr.textContent?.includes(name));
  const direct = byRole(row ?? page.root, 'button', new RegExp(`^Delete(: ${name})?$`));
  if (direct) {
    await press(direct);
  } else {
    await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
  }
  return waitFor(() => byRole(page.root, 'alertdialog'), 'the delete confirmation');
}

describe('admin blog categories: list', () => {
  it('asks with no search, titles the page and always shows the Arabic name', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params ?? {}).toEqual({});
    expect(page.meta().title).toBe('Blog categories');
    expect(hasText(page.root, 'Rehab')).toBe(true);
    expect(hasText(page.root, 'Rehab AR')).toBe(true);
    expect(page.api.unmatched).toEqual([]);

    page.unmount();
    const english = await open(TWO, {}, false);
    expect(hasText(english.root, 'Rehab AR')).toBe(true);
  });

  it('links to the create form and to each category\'s edit form', async () => {
    const page = await open();

    expect(byRole(page.root, 'link', 'Create category')?.getAttribute('href')).toBe('/admin-dashboard/blog-categories/create');
    expect(actEdit(page, 'Rehab')?.getAttribute('href')).toBe('/admin-dashboard/blog-categories/c1/edit');
  });

  it('searches after a pause', async () => {
    const page = await open();

    await typeInto(page.root.querySelector('input'), 'reh');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'reh', 'the search request');
  });

  it('switches a category on or off', async () => {
    const page = await open(TWO, { 'PATCH /admin/blog-categories/:id/active': { data: { is_active: false } } });

    expect(hasText(page.root, 'Active')).toBe(true);
    await key(byRole(page.root, 'button', 'More actions for Rehab'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Deactivate'), 'the row menu'));
    await waitFor(() => page.api.last('PATCH /admin/blog-categories/:id/active'), 'the switch request');
    expect(page.api.last('PATCH /admin/blog-categories/:id/active')?.url).toBe('/admin/blog-categories/c1/active');
    expect(bodyOf(page.api.last('PATCH /admin/blog-categories/:id/active'))).toEqual({ is_active: false });
  });

  it('saves a new order from the up and down buttons, and hides them while searching', async () => {
    const page = await open(TWO, { 'POST /admin/blog-categories/reorder': {} });

    expect(byRole(page.root, 'button', 'Move Rehab up')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Move Sport down')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(page.root, 'button', 'Move Rehab down'));
    await waitFor(() => page.api.last('POST /admin/blog-categories/reorder'), 'the reorder request');
    expect(bodyOf(page.api.last('POST /admin/blog-categories/reorder'))).toEqual({ ids: ['c2', 'c1'] });

    await typeInto(page.root.querySelector('input'), 'reh');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'reh', 'the search request');
    await flush();
    expect(Array.from(page.root.querySelectorAll('button')).some((b) => /^Move .* (up|down)$/.test(b.textContent?.trim() ?? ''))).toBe(false);
  });

  it('deletes only after confirming, and warns when posts use the category', async () => {
    const page = await open(TWO, { 'DELETE /admin/blog-categories/:id': {} });

    const confirm = await actDelete(page, 'Sport');
    await waitFor(() => hasText(page.root, /used by 3 posts/i), 'the in-use warning');
    expect(byRole(confirm, 'button', 'Delete')?.hasAttribute('disabled')).toBe(true);
    expect(page.api.calls('DELETE /admin/blog-categories/:id')).toHaveLength(0);
    await press(byRole(page.root, 'button', 'Cancel'));

    const free = await actDelete(page, 'Rehab');
    await press(byRole(free, 'button', 'Delete'));
    await waitFor(() => page.api.last('DELETE /admin/blog-categories/:id'), 'the delete request');
    expect(page.api.last('DELETE /admin/blog-categories/:id')?.url).toBe('/admin/blog-categories/c1');
  });

  it('shows different empty copy for none yet and for no match', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No categories yet')).toBe(true);

    await typeInto(none.root.querySelector('input'), 'zzz');
    await waitFor(() => hasText(none.root, 'No matching categories'), 'the no-match copy');
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<BlogCategoriesPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No categories yet')).toBe(false);
    page.api.on(LIST, list(TWO));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Rehab'));
  });
});

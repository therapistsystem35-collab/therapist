// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { invalid, reply } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BlogCategoryFormPage } from './BlogCategories';

/*
 * Characterisation test (UI standardization, Phase 6) for the Form-page pilot, the blog category form: what loads
 * for create and for edit, the validation guard, what is sent, and where Save and Cancel go.
 */

const LIST_URL = '/admin-dashboard/blog-categories';
const CREATE = `${LIST_URL}/create`;
const EDIT = `${LIST_URL}/c1/edit`;
const EDIT_ROUTE = `${LIST_URL}/:categoryId/edit`;

const category = (extra: Record<string, unknown> = {}) => ({
  id: 'c1', name_en: 'Rehab', name_ar: 'تأهيل', slug: 'rehab', description_en: 'Recovery tips', description_ar: null, is_active: false, sort_order: 3, posts_count: 2, ...extra,
});

const catalog = (arabic = false) => ({ data: [], meta: { arabic_enabled: arabic } });
const detail = (extra: Record<string, unknown> = {}, arabic = false) => ({ data: category(extra), meta: { arabic_enabled: arabic, delete_blocked: false, delete_message: '' } });

async function openCreate(routes: Record<string, unknown> = {}, arabic = false) {
  const page = await renderPage(<BlogCategoryFormPage />, { path: CREATE, route: CREATE, panel: 'admin', routes: { 'GET /admin/blog-categories': catalog(arabic), ...routes } as never });
  await waitFor(() => byLabel(page.root, /^Name \(English\)/), 'the create form');
  return page;
}

async function openEdit(extra: Record<string, unknown> = {}, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<BlogCategoryFormPage />, { path: EDIT, route: EDIT_ROUTE, panel: 'admin', routes: { 'GET /admin/blog-categories/:id': detail(extra), ...routes } as never });
  await waitFor(() => byLabel(page.root, /^Name \(English\)/), 'the edit form');
  return page;
}

/** How a person cancels: it leaves for the list without saving. */
async function actCancel(page: { root: HTMLElement }) {
  await press(byRole(page.root, 'link', 'Cancel') ?? byRole(page.root, 'button', 'Cancel'));
}

/** How a person saves. */
async function actSave(page: { root: HTMLElement }, label: string) {
  await press(byRole(page.root, 'button', label));
}

const input = (page: { root: HTMLElement }, label: RegExp | string) => byLabel(page.root, label) as HTMLInputElement;

describe('blog category form: create', () => {
  it('asks the catalog for the Arabic setting, starts blank, and titles the page', async () => {
    const page = await openCreate();

    expect(page.meta().title).toBe('Create category');
    expect(page.meta().breadcrumbs?.at(-1)).toEqual({ url: null, label: 'Create' });
    expect(input(page, /^Name \(English\)/).value).toBe('');
    expect(page.api.calls('GET /admin/blog-categories')).toHaveLength(1);
  });

  it('requires the Arabic name only when the blog is bilingual', async () => {
    const english = await openCreate();
    expect(input(english, /^Name \(Arabic\)/).required).toBe(false);
    english.unmount();

    const bilingual = await openCreate({}, true);
    expect(input(bilingual, /^Name \(Arabic\)/).required).toBe(true);
  });

  it('posts the fields with their defaults and goes back to the list on success', async () => {
    const page = await openCreate({ 'POST /admin/blog-categories': { data: { id: 'new' } } });

    await typeInto(input(page, /^Name \(English\)/), 'Nutrition');
    await actSave(page, 'Create');

    await waitFor(() => page.api.last('POST /admin/blog-categories'));
    expect(page.api.last('POST /admin/blog-categories')?.data).toEqual({ name_en: 'Nutrition', name_ar: '', name_fr: '', description_en: '', description_ar: '', description_fr: '', meta_title: '', meta_description: '', is_active: true, sort_order: 0 });
    await waitFor(() => page.location().pathname === LIST_URL, 'the list');
  });

  it('does not send anything while a required name is missing', async () => {
    const page = await openCreate({ 'POST /admin/blog-categories': { data: { id: 'new' } } });

    await actSave(page, 'Create');

    expect(page.api.calls('POST /admin/blog-categories')).toHaveLength(0);
    expect(page.location().pathname).toBe(CREATE);
  });

  it('keeps the form with the typed values and the server message when the save is refused', async () => {
    const page = await openCreate({ 'POST /admin/blog-categories': invalid({ name_en: ['That name is already used.'] }) });

    await typeInto(input(page, /^Name \(English\)/), 'Nutrition');
    await actSave(page, 'Create');

    await waitFor(() => hasText(page.root, 'That name is already used.'));
    expect(input(page, /^Name \(English\)/).value).toBe('Nutrition');
    expect(page.location().pathname).toBe(CREATE);
  });

  it('shows a retryable error when the catalog fails to load', async () => {
    const page = await renderPage(<BlogCategoryFormPage />, { path: CREATE, route: CREATE, panel: 'admin', routes: { 'GET /admin/blog-categories': reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(byLabel(page.root, /^Name \(English\)/)).toBeNull();
  });
});

describe('blog category form: edit', () => {
  it('loads the category into the form, in both languages and with its settings', async () => {
    const page = await openEdit();

    expect(page.meta().title).toBe('Edit category');
    expect(input(page, /^Name \(English\)/).value).toBe('Rehab');
    expect(input(page, /^Name \(Arabic\)/).value).toBe('تأهيل');
    expect(input(page, 'Description (English)').value).toBe('Recovery tips');
    expect(input(page, 'Order').value).toBe('3');
    expect(byRole(page.root, 'switch')?.getAttribute('aria-checked')).toBe('false');
  });

  it('does not show the form until the category has loaded', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<BlogCategoryFormPage />, { path: EDIT, route: EDIT_ROUTE, panel: 'admin', routes: { 'GET /admin/blog-categories/:id': () => new Promise((resolve) => { release = resolve; }) } });

    expect(byLabel(page.root, /^Name \(English\)/)).toBeNull();
    release(detail());
    await waitFor(() => byLabel(page.root, /^Name \(English\)/));
  });

  it('saves with PUT to that category and goes back to the list', async () => {
    const page = await openEdit({}, { 'PUT /admin/blog-categories/:id': {} });

    await typeInto(input(page, /^Name \(English\)/), 'Rehabilitation');
    await press(byRole(page.root, 'switch'));
    await actSave(page, 'Save changes');

    await waitFor(() => page.api.last('PUT /admin/blog-categories/:id'));
    expect(page.api.last('PUT /admin/blog-categories/:id')?.url).toBe('/admin/blog-categories/c1');
    expect(page.api.last('PUT /admin/blog-categories/:id')?.data).toEqual({ name_en: 'Rehabilitation', name_ar: 'تأهيل', name_fr: '', description_en: 'Recovery tips', description_ar: '', description_fr: '', meta_title: '', meta_description: '', is_active: true, sort_order: 3 });
    await waitFor(() => page.location().pathname === LIST_URL, 'the list');
  });

  it('leaves for the list on Cancel without saving', async () => {
    const page = await openEdit({}, { 'PUT /admin/blog-categories/:id': {} });

    await actCancel(page);

    await waitFor(() => page.location().pathname === LIST_URL, 'the list');
    expect(page.api.calls('PUT /admin/blog-categories/:id')).toHaveLength(0);
  });

  it('shows a retryable error when the category fails to load', async () => {
    const page = await renderPage(<BlogCategoryFormPage />, { path: EDIT, route: EDIT_ROUTE, panel: 'admin', routes: { 'GET /admin/blog-categories/:id': reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on('GET /admin/blog-categories/:id', detail());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byLabel(page.root, /^Name \(English\)/));
  });
});

describe('blog category form: frame', () => {
  it('has a link back to the categories list, and shows every section instead of hiding some', async () => {
    const page = await openEdit();

    expect(byRole(page.root, 'link', 'Back to categories')?.getAttribute('href')).toBe(LIST_URL);
    for (const heading of ['Names', 'Descriptions', 'Settings']) {
      expect(byRole(page.root, 'heading', heading)).not.toBeNull();
    }
    expect(page.root.querySelector('details')).toBeNull();
  });

  it('keeps Save and Cancel in one save bar that submits this form', async () => {
    const page = await openEdit();

    const bar = page.root.querySelector('section[aria-label="Save changes"]') as HTMLElement;
    expect(bar).not.toBeNull();
    expect(byRole(bar, 'button', 'Save changes')?.getAttribute('form')).toBe('blog-category-form');
    expect(byRole(bar, 'button', 'Cancel')).not.toBeNull();
  });

  it('shows a busy skeleton while the category loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<BlogCategoryFormPage />, { path: EDIT, route: EDIT_ROUTE, panel: 'admin', routes: { 'GET /admin/blog-categories/:id': () => new Promise((resolve) => { release = resolve; }) } });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release(detail());
    await waitFor(() => byLabel(page.root, /^Name \(English\)/));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });
});

// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AssessmentDictionaryPage } from './AssessmentDictionary';

const URL = '/admin-dashboard/assessment-dictionary';
const CATEGORIES = 'GET /admin/assessment-dictionary/categories';
const FILES = 'GET /admin/assessment-dictionary/files';
const FOLDER = 'GET /admin/assessment-dictionary/categories/:id/files';

/*
 * Like the real API: `id` / `parent_id` are EncryptedIds, a different string on every encoding (so a `parent_id`
 * never equals its parent's `id`); the page must link and address folders by the stable `key` / `parent_key`.
 */
const category = (key: string, name: string, parent: string | null, files = 0, children = 0, order = 0) => ({
  id: `enc-${key}-1`,
  key,
  name,
  parent_id: parent === null ? null : `enc-${parent}-2`,
  parent_key: parent,
  sort_order: order,
  files_count: files,
  children_count: children,
});

/* Neuro › Spine (1 file) ; Ortho */
const TREE = {
  data: [category('neuro', 'Neuro', null, 0, 1), category('spine', 'Spine', 'neuro', 1), category('ortho', 'Ortho', null, 0, 0, 1)],
  meta: { extensions: ['pdf', 'docx', 'png'], max_bytes: 1024 * 1024 },
};

const FILE_ROW = {
  id: 'f1',
  category_id: 'enc-spine-3',
  category_key: 'spine',
  category_path: ['Neuro', 'Spine'],
  title: 'ASIA chart',
  description: null,
  file_name: 'asia.pdf',
  extension: 'pdf',
  mime_type: 'application/pdf',
  file_size: 900,
  file_size_label: '900 B',
  sort_order: 0,
  previewable: true,
  updated_at: null,
};

const PAGE = { data: [FILE_ROW], meta: { total: 1, per_page: 25, current_page: 1, last_page: 1, from: 1, to: 1 } };

async function open(path = URL, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<AssessmentDictionaryPage />, {
    path,
    route: URL,
    panel: 'admin',
    routes: { [CATEGORIES]: TREE, [FILES]: PAGE, [FOLDER]: { data: [] }, ...routes } as never,
  });
  await waitFor(() => page.api.calls(CATEGORIES).length > 0);
  await flush();
  return page;
}

async function menu(page: { root: HTMLElement }, name: string, item: string) {
  await key(await waitFor(() => byRole(page.root, 'button', `More actions for ${name}`), `the ${name} menu`), 'Enter');
  await press(await waitFor(() => byRole(document.body, 'menuitem', item), `the ${item} item`));
}

describe('admin assessment dictionary', () => {
  it('shows the top-level categories as tabs, and the open one\'s folders as cards', async () => {
    const page = await open();

    expect(page.meta().title).toBe('Assessment dictionary');
    expect(allByRole(page.root, 'tab').map((tab) => tab.textContent)).toEqual(['Neuro 1', 'Ortho 0']);
    expect(byRole(page.root, 'button', /^Spine/)).not.toBeNull();
    expect(hasText(page.root, '1 file')).toBe(true);
    await waitFor(() => page.api.calls(FOLDER).length > 0, 'the folder files');
    expect(page.api.last(FOLDER)?.url).toBe('/admin/assessment-dictionary/categories/enc-neuro-1/files');
    expect(page.api.unmatched).toEqual([]);
  });

  it('opens a folder card and lists its files with their actions', async () => {
    const page = await open(URL, { [FOLDER]: { data: [FILE_ROW] } });

    await press(await waitFor(() => byRole(page.root, 'button', /^Spine/), 'the Spine card'));
    await waitFor(() => page.location().search === '?category=spine', 'the folder URL');
    await waitFor(() => hasText(page.root, 'ASIA chart'), 'the folder\'s file');

    expect(page.api.last(FOLDER)?.url).toBe('/admin/assessment-dictionary/categories/enc-spine-1/files');
    expect(byRole(page.root, 'link', 'Neuro')).not.toBeNull();
    expect(byRole(page.root, 'button', /^Edit/)).not.toBeNull();

    expect(byRole(page.root, 'button', 'Back')).toBeNull();
    await press(byRole(page.root, 'link', 'Neuro'));
    await waitFor(() => page.location().search === '?category=neuro', 'the parent URL');
  });

  it('creates a subcategory under a folder from its card menu', async () => {
    const page = await open(URL, { 'POST /admin/assessment-dictionary/categories': { data: { id: 'new' } } });

    await menu(page, 'Spine', 'Add subcategory');
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the category dialog');
    await typeInto(byLabel(dialog, /^Name/), 'ASIA');
    await press(byRole(dialog, 'button', 'Create'));

    await waitFor(() => page.api.calls('POST /admin/assessment-dictionary/categories').length > 0, 'the create request');
    expect(bodyOf(page.api.last('POST /admin/assessment-dictionary/categories'))).toEqual({ name: 'ASIA', parent_id: 'enc-spine-1' });
  });

  it('does not offer a folder or its subfolders as its own new parent', async () => {
    const page = await open();

    await menu(page, 'Neuro', 'Rename or move');
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the category dialog');
    const parent = byLabel(dialog, /^Parent category/) as HTMLSelectElement;

    expect(Array.from(parent.options).map((option) => option.textContent)).toEqual(['None (top level)', 'Ortho']);
  });

  it('moves a folder under another parent: the form starts on its current parent and sends the new parent\'s id', async () => {
    const page = await open(`${URL}?category=spine`, { 'PUT /admin/assessment-dictionary/categories/:id': { data: { updated: true } } });

    await menu(page, 'Spine', 'Rename or move');
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the category dialog');
    const parent = byLabel(dialog, /^Parent category/) as HTMLSelectElement;
    expect(parent.value).toBe('neuro');

    await choose(parent, 'ortho');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitFor(() => page.api.calls('PUT /admin/assessment-dictionary/categories/:id').length > 0, 'the save request');

    expect(page.api.last('PUT /admin/assessment-dictionary/categories/:id')?.url).toBe('/admin/assessment-dictionary/categories/enc-spine-1');
    expect(bodyOf(page.api.last('PUT /admin/assessment-dictionary/categories/:id'))).toEqual({ name: 'Spine', parent_id: 'enc-ortho-1' });
  });

  it('reorders top-level categories by their ids', async () => {
    const page = await open(URL, { 'POST /admin/assessment-dictionary/categories/reorder': { data: { updated: true } } });

    await menu(page, 'Neuro', 'Move later');
    await waitFor(() => page.api.calls('POST /admin/assessment-dictionary/categories/reorder').length > 0, 'the reorder request');
    expect(bodyOf(page.api.last('POST /admin/assessment-dictionary/categories/reorder'))).toEqual({ ids: ['enc-ortho-1', 'enc-neuro-1'] });
  });

  it('starts a file\'s edit form on its own category', async () => {
    const page = await open(`${URL}?category=spine`, { [FOLDER]: { data: [FILE_ROW] } });

    await press(await waitFor(() => byRole(page.root, 'button', /^Edit/), 'the edit button'));
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the file dialog');
    expect((byLabel(dialog, /^Category/) as HTMLSelectElement).value).toBe('spine');
  });

  it('blocks deleting a folder that still holds a file', async () => {
    const page = await open();

    await menu(page, 'Spine', 'Delete');
    const confirm = await waitFor(() => byRole(document.body, 'alertdialog'), 'the delete confirmation');

    expect(hasText(confirm, '"Spine" still holds 1 file. Move or delete them first.')).toBe(true);
    expect((byRole(confirm, 'button', 'Delete') as HTMLButtonElement).disabled).toBe(true);
  });

  it('uploads into the open folder and refuses a file that is too large first', async () => {
    const page = await open();

    await press(await waitFor(() => byRole(page.root, 'button', 'Upload a file here'), 'the upload button'));
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the upload dialog');
    expect((byLabel(dialog, /^Category/) as HTMLSelectElement).value).toBe('neuro');

    const input = dialog.querySelector('input[type="file"]') as HTMLInputElement;
    const big = new File([new Uint8Array(2 * 1024 * 1024)], 'big.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [big], configurable: true });
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await flush();

    expect(hasText(dialog, 'This file is larger than 1 MB.')).toBe(true);
    await press(byRole(dialog, 'button', 'Upload'));
    await flush();
    expect(page.api.calls('POST /admin/assessment-dictionary/files')).toEqual([]);
  });

  it('searches every category in a table instead of the folders', async () => {
    const page = await open();

    await typeInto(byLabel(page.root, /Search titles/), 'asia');
    await waitFor(() => page.api.last(FILES)?.params?.search === 'asia', 'the search request');
    await waitFor(() => hasText(page.root, 'Neuro / Spine'), 'the result path');
    expect(allByRole(page.root, 'tab')).toEqual([]);
  });
});

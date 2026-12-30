// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AssessmentDictionaryPage } from './AssessmentDictionary';

const URL = '/admin-dashboard/assessment-dictionary';
const CATEGORIES = 'GET /admin/assessment-dictionary/categories';
const FILES = 'GET /admin/assessment-dictionary/files';

const category = (id: string, name: string, parent: string | null, files = 0, children = 0, order = 0) => ({
  id,
  name,
  parent_id: parent,
  sort_order: order,
  files_count: files,
  children_count: children,
});

const TREE = {
  data: [category('neuro', 'Neuro', null, 0, 1), category('spine', 'Spine', 'neuro', 1), category('ortho', 'Ortho', null, 0, 0, 1)],
  meta: { extensions: ['pdf', 'docx', 'png'], max_bytes: 1024 * 1024 },
};

const FILE_ROW = {
  id: 'f1',
  category_id: 'spine',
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

async function open(routes: Record<string, unknown> = {}) {
  const page = await renderPage(<AssessmentDictionaryPage />, { path: URL, panel: 'admin', routes: { [CATEGORIES]: TREE, [FILES]: PAGE, ...routes } as never });
  await waitFor(() => page.api.calls(CATEGORIES).length > 0 && page.api.calls(FILES).length > 0);
  await flush();
  return page;
}

async function menu(page: { root: HTMLElement }, name: string, item: string) {
  await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
  await press(await waitFor(() => byRole(document.body, 'menuitem', item), `the ${item} item`));
}

describe('admin assessment dictionary', () => {
  it('shows the category tree with total counts and the files with their category path', async () => {
    const page = await open();

    expect(page.meta().title).toBe('Assessment dictionary');
    expect(hasText(page.root, 'Neuro')).toBe(true);
    expect(hasText(page.root, 'Spine')).toBe(true);
    expect(hasText(page.root, 'ASIA chart')).toBe(true);
    expect(hasText(page.root, 'Neuro / Spine')).toBe(true);
    expect(page.api.last(FILES)?.params).toEqual({ search: undefined, category: undefined, page: undefined });
    expect(page.api.unmatched).toEqual([]);
  });

  it('filters the files by a category picked in the tree', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', /^Neuro/));
    await waitFor(() => page.api.last(FILES)?.params?.category === 'neuro', 'the filtered request');
  });

  it('creates a subcategory under the chosen parent', async () => {
    const page = await open({ 'POST /admin/assessment-dictionary/categories': { data: { id: 'new' } } });

    await menu(page, 'Ortho', 'Add subcategory');
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the category dialog');
    await typeInto(byLabel(dialog, /^Name/), 'Knee');
    await press(byRole(dialog, 'button', 'Create'));

    await waitFor(() => page.api.calls('POST /admin/assessment-dictionary/categories').length > 0, 'the create request');
    expect(bodyOf(page.api.last('POST /admin/assessment-dictionary/categories'))).toEqual({ name: 'Knee', parent_id: 'ortho' });
  });

  it('does not offer a category or its subcategories as its own new parent', async () => {
    const page = await open();

    await menu(page, 'Neuro', 'Rename or move');
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the category dialog');
    const parent = byLabel(dialog, /^Parent category/) as HTMLSelectElement;
    const offered = Array.from(parent.options).map((option) => option.textContent);

    expect(offered).toEqual(['None (top level)', 'Ortho']);
  });

  it('blocks deleting a category that still holds a subcategory', async () => {
    const page = await open();

    await menu(page, 'Neuro', 'Delete');
    const confirm = await waitFor(() => byRole(document.body, 'alertdialog'), 'the delete confirmation');

    expect(hasText(confirm, '"Neuro" still holds 1 subcategory. Move or delete them first.')).toBe(true);
    expect((byRole(confirm, 'button', 'Delete') as HTMLButtonElement).disabled).toBe(true);
  });

  it('refuses a file that is too large before uploading it', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Upload file'));
    const dialog = await waitFor(() => byRole(document.body, 'dialog'), 'the upload dialog');
    await choose(byLabel(dialog, /^Category/), 'spine');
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
});

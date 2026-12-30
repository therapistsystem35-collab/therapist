// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { byLabel, byRole, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioLibraryPage } from './PhysioLibraryPage';

const URL = '/physio-dashboard/library';
const TREE = 'GET /physio/library';
const FILES = 'GET /physio/library/files';

const category = (id: string, name: string, parent: string | null, files = 0, children = 0) => ({
  id,
  name,
  parent_id: parent,
  sort_order: 0,
  files_count: files,
  children_count: children,
});

const CATEGORIES = [category('neuro', 'Neuro', null, 1, 1), category('spine', 'Spinal cord', 'neuro', 2), category('ortho', 'Ortho', null)];

const document = (id: string, title: string, path: string[], extra: Record<string, unknown> = {}) => ({
  id,
  category_id: 'neuro',
  category_path: path,
  title,
  description: null,
  file_name: `${title}.pdf`,
  extension: 'pdf',
  mime_type: 'application/pdf',
  file_size: 2048,
  file_size_label: '2 KB',
  sort_order: 0,
  previewable: true,
  updated_at: null,
  ...extra,
});

async function open(path = URL, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<PhysioLibraryPage />, { path, route: URL, panel: 'physio', routes: { [TREE]: { data: CATEGORIES }, ...routes } as never });
  await waitFor(() => page.api.calls(TREE).length > 0);
  await flush();
  return page;
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('physio library', () => {
  it('shows the top-level categories with their file counts, subfolders included', async () => {
    const page = await open();

    expect(page.meta().title).toBe('Library');
    expect(hasText(page.root, 'All categories')).toBe(true);
    // Neuro holds 1 document itself and 2 in Spinal cord.
    expect(hasText(page.root, '3 documents')).toBe(true);
    expect(hasText(page.root, 'No documents')).toBe(true);
    expect(page.api.calls(FILES)).toEqual([]);
    expect(page.api.unmatched).toEqual([]);
  });

  it('opens a category from the URL with its breadcrumb, subcategories and documents', async () => {
    const page = await open(`${URL}?category=neuro`, {
      [FILES]: { data: [document('d1', 'Berg balance', ['Neuro'], { description: 'Balance test' })] },
    });
    await waitFor(() => hasText(page.root, 'Berg balance'), 'the document');

    expect(page.api.last(FILES)?.params).toEqual({ category: 'neuro' });
    expect(byRole(page.root, 'link', 'Library')).not.toBeNull();
    expect(hasText(page.root, 'Spinal cord')).toBe(true);
    expect(hasText(page.root, 'Balance test')).toBe(true);
    expect(hasText(page.root, 'PDF · 2 KB')).toBe(true);
    expect(byRole(page.root, 'button', 'Back to Library')).not.toBeNull();
  });

  it('walks into a subcategory and back one level at a time', async () => {
    const page = await open(`${URL}?category=neuro`, { [FILES]: { data: [] } });

    await press(await waitFor(() => byRole(page.root, 'button', /^Spinal cord/), 'the subcategory'));
    await waitFor(() => page.location().search === '?category=spine', 'the subcategory URL');
    expect(page.api.last(FILES)?.params).toEqual({ category: 'spine' });

    await press(byRole(page.root, 'button', 'Back'));
    await waitFor(() => page.location().search === '?category=neuro', 'the parent URL');
  });

  it('searches every category and shows where each result lives', async () => {
    const page = await open(URL, { [FILES]: { data: [document('d2', 'ASIA chart', ['Neuro', 'Spinal cord'])] } });

    await typeInto(byLabel(page.root, 'Search documents in every category'), 'asia');
    await waitFor(() => page.api.calls(FILES).length > 0, 'the search request');
    await waitFor(() => hasText(page.root, 'ASIA chart'), 'the result');

    expect(page.api.last(FILES)?.params).toEqual({ search: 'asia' });
    expect(hasText(page.root, 'Results for “asia”')).toBe(true);
    expect(hasText(page.root, 'Neuro / Spinal cord')).toBe(true);
  });

  it('says when a search finds nothing', async () => {
    const page = await open(URL, { [FILES]: { data: [] } });

    await typeInto(byLabel(page.root, 'Search documents in every category'), 'zzz');
    await waitFor(() => hasText(page.root, 'No documents found'), 'the no-results state');
  });

  it('downloads through a short-lived link, and views a PDF in a new tab', async () => {
    const assign = vi.fn();
    vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign } as Location);
    const openTab = vi.spyOn(window, 'open').mockReturnValue(null);
    const page = await open(`${URL}?category=neuro`, {
      [FILES]: { data: [document('d1', 'Berg balance', ['Neuro'])] },
      'GET /physio/library/files/d1/url': { data: { url: 'https://files.example/berg' } },
    });

    await press(await waitFor(() => byRole(page.root, 'button', 'Download'), 'the download button'));
    await waitFor(() => assign.mock.calls.length > 0, 'the download');
    expect(assign).toHaveBeenCalledWith('https://files.example/berg');
    expect(page.api.last('GET /physio/library/files/d1/url')?.params).toEqual({ inline: undefined });

    await press(byRole(page.root, 'button', 'View'));
    await waitFor(() => openTab.mock.calls.length > 0, 'the preview tab');
    expect(openTab).toHaveBeenCalledWith('https://files.example/berg', '_blank', 'noopener');
    expect(page.api.last('GET /physio/library/files/d1/url')?.params).toEqual({ inline: 1 });
  });

  it('shows the empty library, a missing category and a failed load', async () => {
    const empty = await open(URL, { [TREE]: { data: [] } });
    expect(hasText(empty.root, 'The library is empty')).toBe(true);
    empty.unmount();

    const missing = await open(`${URL}?category=gone`);
    expect(hasText(missing.root, 'This category is no longer available')).toBe(true);
    missing.unmount();

    const failed = await open(URL, { [TREE]: reply(500, { message: 'Server error' }) });
    await waitFor(() => byRole(failed.root, 'button', /Try again|Retry/), 'the retry button');
  });
});

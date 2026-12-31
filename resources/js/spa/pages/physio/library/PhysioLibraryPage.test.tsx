// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byLabel, byRole, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioLibraryPage } from './PhysioLibraryPage';

const URL = '/physio-dashboard/library';
const TREE = 'GET /physio/library';
const FILES = 'GET /physio/library/files';

/*
 * Like the real API: `id` / `parent_id` are EncryptedIds, a different string on every encoding (so a `parent_id`
 * never equals its parent's `id`); the page must link and address folders by the stable `key` / `parent_key`.
 */
const category = (key: string, name: string, parent: string | null, files = 0, children = 0) => ({
  id: `enc-${key}-1`,
  key,
  name,
  parent_id: parent === null ? null : `enc-${parent}-2`,
  parent_key: parent,
  sort_order: 0,
  files_count: files,
  children_count: children,
});

/* Neuro (1 file) › Spinal cord (2 files) › ASIA (0) ; Ortho (0) */
const CATEGORIES = [
  category('neuro', 'Neuro', null, 1, 1),
  category('spine', 'Spinal cord', 'neuro', 2, 1),
  category('asia', 'ASIA', 'spine', 0),
  category('ortho', 'Ortho', null),
];

const document = (id: string, title: string, path: string[], extra: Record<string, unknown> = {}) => ({
  id,
  category_id: 'enc-neuro-3',
  category_key: 'neuro',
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
  const page = await renderPage(<PhysioLibraryPage />, {
    path,
    route: URL,
    panel: 'physio',
    routes: { [TREE]: { data: CATEGORIES }, [FILES]: { data: [] }, ...routes } as never,
  });
  await waitFor(() => page.api.calls(TREE).length > 0);
  await flush();
  return page;
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('physio library', () => {
  it('shows the top-level categories as tabs and opens the first one', async () => {
    const page = await open(URL, { [FILES]: { data: [document('d1', 'Berg balance', ['Neuro'], { description: 'Balance test' })] } });
    await waitFor(() => hasText(page.root, 'Berg balance'), 'the first tab\'s documents');

    expect(page.meta().title).toBe('Library');
    expect(allByRole(page.root, 'tab').map((tab) => tab.textContent)).toEqual(['Neuro 3', 'Ortho 0']);
    expect(byRole(page.root, 'tab', /^Neuro/)?.getAttribute('aria-selected')).toBe('true');
    expect(page.api.last(FILES)?.params).toEqual({ category: 'enc-neuro-1' });
    // The subfolder card says what it holds, files counted through its own subfolders.
    expect(hasText(page.root, '1 folder · 2 documents')).toBe(true);
    expect(hasText(page.root, 'Balance test')).toBe(true);
    expect(hasText(page.root, 'PDF · 2 KB')).toBe(true);
    // At the top of a tab there is no breadcrumb, and never a Back button.
    expect(byRole(page.root, 'navigation', /breadcrumb/i)).toBeNull();
    expect(byRole(page.root, 'button', 'Back')).toBeNull();
    expect(page.api.unmatched).toEqual([]);
  });

  it('opens a folder card, shows the breadcrumb inside the tab, and climbs out through it', async () => {
    const page = await open();

    await press(await waitFor(() => byRole(page.root, 'button', /^Spinal cord/), 'the folder card'));
    await waitFor(() => page.location().search === '?category=spine', 'the folder URL');
    expect(page.api.last(FILES)?.params).toEqual({ category: 'enc-spine-1' });
    expect(byRole(page.root, 'link', 'Neuro')).not.toBeNull();
    expect(byRole(page.root, 'tab', /^Neuro/)?.getAttribute('aria-selected')).toBe('true');
    expect(byRole(page.root, 'button', /^ASIA/)).not.toBeNull();

    expect(byRole(page.root, 'button', 'Back')).toBeNull();
    await press(byRole(page.root, 'link', 'Neuro'));
    await waitFor(() => page.location().search === '?category=neuro', 'the parent URL');
  });

  it('switches to another top-level category from its tab', async () => {
    const page = await open();

    await press(byRole(page.root, 'tab', /^Ortho/));
    await waitFor(() => page.location().search === '?category=ortho', 'the tab URL');
    await waitFor(() => hasText(page.root, 'No documents here yet'), 'the empty folder');
  });

  it('searches every category and shows where each result lives', async () => {
    const page = await open(URL, { [FILES]: (request: { params?: Record<string, unknown> }) => ({ data: request.params?.search ? [document('d2', 'ASIA chart', ['Neuro', 'Spinal cord'])] : [] }) });

    await typeInto(byLabel(page.root, 'Search documents in every category'), 'asia');
    await waitFor(() => hasText(page.root, 'ASIA chart'), 'the result');

    expect(page.api.last(FILES)?.params).toEqual({ search: 'asia' });
    expect(hasText(page.root, 'Results for “asia”')).toBe(true);
    expect(hasText(page.root, 'Neuro / Spinal cord')).toBe(true);
    expect(allByRole(page.root, 'tab')).toEqual([]);
  });

  it('says when a search finds nothing', async () => {
    const page = await open();

    await typeInto(byLabel(page.root, 'Search documents in every category'), 'zzz');
    await waitFor(() => hasText(page.root, 'No documents found'), 'the no-results state');
  });

  it('downloads through a short-lived link, and views a PDF in a new tab', async () => {
    const assign = vi.fn();
    vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign } as Location);
    const openTab = vi.spyOn(window, 'open').mockReturnValue(null);
    const page = await open(URL, {
      [FILES]: { data: [document('d1', 'Berg balance', ['Neuro'])] },
      'GET /physio/library/files/d1/url': { data: { url: 'https://files.example/berg' } },
    });

    await press(await waitFor(() => byRole(page.root, 'button', 'Download'), 'the download button'));
    await waitFor(() => assign.mock.calls.length > 0, 'the download');
    expect(assign).toHaveBeenCalledWith('https://files.example/berg');
    expect(page.api.last('GET /physio/library/files/d1/url')?.params).toEqual({ inline: undefined });

    // A popup blocker refuses a tab opened after the request, so a blank tab opens on the click; when that is blocked
    // too (null here), the link opens directly once it arrives.
    await press(byRole(page.root, 'button', 'View'));
    expect(openTab).toHaveBeenNthCalledWith(1, '', '_blank');
    await waitFor(() => openTab.mock.calls.length > 1, 'the preview tab');
    expect(openTab).toHaveBeenNthCalledWith(2, 'https://files.example/berg', '_blank', 'noopener');
    expect(page.api.last('GET /physio/library/files/d1/url')?.params).toEqual({ inline: 1 });
  });

  it('shows the empty library, a missing folder and a failed load', async () => {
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

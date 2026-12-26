// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { StoragePage } from './Storage';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Storage: requests, states, and the link to the
 * therapist. Only `actView` and `actSearch` know how a person operates the page.
 */

const URL = '/admin-dashboard/storage';
const LIST = 'GET /admin/storage';

const row = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  name,
  email: `${id}@example.test`,
  initial: name[0],
  file_count: 1200,
  used_label: '1.2 GB',
  quota_label: '5 GB',
  used_percent: 24,
  used_percent_label: '24',
  status: 'ok',
  ...extra,
});

function overview(rows: unknown[], extra: { total?: number; hasMore?: boolean; page?: number } = {}) {
  return {
    data: { therapists: rows, total_used_label: '9.9 GB', total_therapists: rows.length, near_limit_count: 2, at_limit_count: 1 },
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: extra.page ?? 1, has_more: extra.hasMore ?? false },
  };
}

async function open(rows: unknown[] = [row('t1', 'Maya Saab')], extra = {}) {
  const page = await renderPage(<StoragePage />, { path: URL, panel: 'admin', routes: { [LIST]: overview(rows, extra) } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person opens a therapist from a row. */
const actView = (page: { root: HTMLElement }, name: string) => byRole(page.root, 'link', new RegExp(`^View(: ${name})?$`));

/** How a person searches: it settles after a short pause. */
async function actSearch(page: { root: HTMLElement }, text: string) {
  await typeInto(byRole(page.root, 'searchbox') ?? page.root.querySelector('input[type="search"], input'), text);
}

describe('admin storage', () => {
  it('asks for page one, titles the page and shows the row and the totals', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toMatchObject({ page: 1 });
    expect(page.meta().title).toBe('Storage');
    expect(hasText(page.root, 'Maya Saab')).toBe(true);
    expect(hasText(page.root, '9.9 GB')).toBe(true);
    expect(hasText(page.root, '1.2 GB')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('shows the usage percent as the server sent it with the Utilized caption', async () => {
    const page = await open([row('t1', 'Maya Saab', { used_percent: 12.5, used_percent_label: '12.50' })]);

    expect(hasText(page.root, '12.5%')).toBe(true);
    expect(hasText(page.root, '12.50%')).toBe(false);
    expect(hasText(page.root, 'Utilized')).toBe(true);
  });

  it('links each row to that therapist', async () => {
    const page = await open();

    expect(actView(page, 'Maya Saab')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=t1');
  });

  it('searches after a pause and starts again at page one', async () => {
    const page = await open([row('t1', 'Maya Saab')], { total: 40, hasMore: true });

    await actSearch(page, 'maya');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'maya', 'the search request');
    expect(page.api.last(LIST)?.params).toMatchObject({ search: 'maya', page: 1 });
  });

  it('pages forward', async () => {
    const page = await open([row('t1', 'Maya Saab')], { total: 40, hasMore: true });

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2, 'page two');
  });

  it('shows the empty copy when nobody matches', async () => {
    const page = await open([]);

    expect(hasText(page.root, 'No therapists found')).toBe(true);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<StoragePage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No therapists found')).toBe(false);
    page.api.on(LIST, overview([row('t1', 'Maya Saab')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Maya Saab'));
  });
});

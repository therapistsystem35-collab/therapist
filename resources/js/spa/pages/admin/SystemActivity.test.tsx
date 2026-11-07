// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { ActivityList, ActivityRow } from '../../lib/api/admin/system';
import { SystemActivityPage } from './SystemActivity';

const LIST = 'GET /admin/system-activity';

const event = (id: string, extra: Partial<ActivityRow> = {}): ActivityRow => ({
  id,
  timestamp: '2026-11-05 10:00',
  time_ago: '1 day ago',
  time_exact: 'Nov 5, 10:00',
  time_iso: '2026-11-05T10:00:00Z',
  actor: 'Dr. Maya Saab',
  actor_role: 'Physio',
  action: 'patient.updated',
  action_label: 'Patient updated',
  description: 'Updated patient Rana Haddad',
  about: 'Rana Haddad',
  category: 'update',
  entity_type: 'App\\Models\\Patient',
  entity_id: '42',
  entity_url: '/admin-dashboard/patients/p1',
  details: [{ label: 'IP address', value: '10.0.0.1' }],
  changes: [{ label: 'Phone', before: '+961 1', after: '+961 2' }],
  ...extra,
});

function feed(rows: ActivityRow[] = [event('a1'), event('a2', { description: 'Signed in', action: 'auth.login', action_label: 'Signed in', changes: [] })], meta: Partial<ActivityList['meta']> = {}, extra: Partial<ActivityList> = {}): ActivityList {
  return {
    data: rows,
    meta: { per_page: 100, next_cursor: null, prev_cursor: null, has_more: false, ...meta },
    fell_back: false,
    timezone: 'Asia/Beirut',
    options: {
      panels: [{ value: 'all', label: 'All panels' }, { value: 'physio', label: 'Physio' }],
      actions: [{ value: 'patient.updated', label: 'Patient updated' }, { value: 'auth.login', label: 'Signed in' }],
      actors: [{ value: 'u1', label: 'Dr. Maya Saab' }],
      entities: [{ value: 'patient', label: 'Patient' }],
    },
    ...extra,
  };
}

const open = (answer: Handler | ActivityList = feed()) =>
  renderPage(<SystemActivityPage />, { path: '/admin-dashboard/system-activity', panel: 'admin', routes: { [LIST]: answer } });

async function loaded(answer?: Handler | ActivityList) {
  const page = await open(answer);
  await waitFor(() => hasText(page.root, 'Signed in'), 'the feed');
  return page;
}

const lastParams = (page: { api: { last: (key: string) => RecordedRequest | undefined } }) => page.api.last(LIST)?.params ?? {};

describe('SystemActivityPage', () => {
  it('lists the newest events with who, what and about', async () => {
    const page = await loaded();

    expect(page.api.calls(LIST)[0].params).toEqual({ search: undefined, panel: 'all', action: 'all', actor: 'all', entity: 'all', date_preset: 'all', date_from: undefined, date_to: undefined, per_page: 100, cursor: undefined });
    expect(hasText(page.root, 'Updated patient Rana Haddad')).toBe(true);
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/admin-dashboard/patients/p1');
    expect(hasText(page.root, 'Showing 1 to 2 events')).toBe(true);
    expect(byRole(page.root, 'button', 'Next page')).toBeNull();
  });

  it('shows one event in full, with its changes and raw ids', async () => {
    const page = await loaded();

    await press(allByRole(page.root, 'button', /View details/)[0]);
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Activity details/));
    expect(hasText(dialog, 'Dr. Maya Saab (Physio)')).toBe(true);
    expect(hasText(dialog, '10.0.0.1')).toBe(true);
    expect(hasText(dialog, 'Phone+961 1+961 2')).toBe(true);
    expect(hasText(dialog, 'App\\Models\\Patient')).toBe(true);
  });

  it('filters by panel, action type and search, back on the first page', async () => {
    const page = await loaded();

    await choose(byLabel(page.root, 'Panel'), 'physio');
    await waitFor(() => lastParams(page).panel === 'physio');

    await press(byRole(page.root, 'combobox', 'Filter by action type'));
    await press(await waitFor(() => byRole(page.root, 'option', 'Signed in')));
    await waitFor(() => lastParams(page).action === 'auth.login');

    await typeInto(byLabel(page.root, 'Search action, actor, entity, or email...'), 'maya');
    await waitFor(() => lastParams(page).search === 'maya', 'the debounced search');
    expect(lastParams(page)).toMatchObject({ panel: 'physio', action: 'auth.login', cursor: undefined });
  });

  it('uses a date preset, and sends a custom range only once applied', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', '7 days'));
    await waitFor(() => lastParams(page).date_preset === '7d');

    await press(byRole(page.root, 'radio', 'Custom'));
    await waitFor(() => lastParams(page).date_preset === 'custom');
    expect(lastParams(page).date_from).toBeUndefined();
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
  });

  it('pages with the cursor and counts on from the page before', async () => {
    const page = await loaded((request: RecordedRequest) => (request.params?.cursor === 'next-1'
      ? feed([event('a3', { description: 'Signed in' })], { prev_cursor: 'prev-1' })
      : feed(undefined, { next_cursor: 'next-1', has_more: true, per_page: 2 })));
    expect(hasText(page.root, 'Showing 1 to 2 events · more available')).toBe(true);

    await press(byRole(page.root, 'button', 'Next page'));

    await waitFor(() => lastParams(page).cursor === 'next-1');
    await waitFor(() => hasText(page.root, 'Showing 101 to 101 events'), 'the second page');
    expect(byRole(page.root, 'button', 'Previous page')?.hasAttribute('disabled')).toBe(false);
  });

  it('starts over from the first page when the server drops a stale cursor', async () => {
    const page = await loaded((request: RecordedRequest) => (request.params?.cursor === 'next-1'
      ? feed(undefined, { next_cursor: 'next-1', has_more: true }, { fell_back: true })
      : feed(undefined, { next_cursor: 'next-1', has_more: true })));

    await press(byRole(page.root, 'button', 'Next page'));

    await waitFor(() => lastParams(page).cursor === undefined && page.api.calls(LIST).length >= 3, 'the first page again');
    expect(hasText(page.root, 'Showing 1 to 2 events')).toBe(true);
  });

  it('tells an empty log from filters that match nothing, and clears the filters', async () => {
    const empty = await open(feed([]));
    await waitFor(() => hasText(empty.root, 'No activity recorded yet'));
    expect(hasText(empty.root, 'Showing 0 events')).toBe(true);
    empty.unmount();

    const page = await open((request: RecordedRequest) => (request.params?.panel === 'physio' ? feed([]) : feed()));
    await waitFor(() => hasText(page.root, 'Signed in'), 'the feed');
    await choose(byLabel(page.root, 'Panel'), 'physio');
    await waitFor(() => hasText(page.root, 'No activity matches your filters'));

    await press(allByRole(page.root, 'button', 'Clear filters').at(-1)!);
    await waitFor(() => lastParams(page).panel === 'all');
  });

  it('offers a retry when the feed cannot load', async () => {
    const page = await open(reply(500, {}));

    await waitFor(() => byRole(page.root, 'button', 'Try again'));
  });
});

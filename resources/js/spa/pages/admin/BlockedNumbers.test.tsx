// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BlockedNumbersPage } from './BlockedNumbers';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

const URL = '/admin-dashboard/blocked-numbers';
const LIST = 'GET /admin/blocked-numbers';

async function open(numbers: unknown[]) {
  const page = await renderPage(<BlockedNumbersPage />, { path: URL, panel: 'admin', routes: { [LIST]: { data: { numbers, therapists: [] } } } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

describe('admin Blocked numbers', () => {
  it('says so when no number is blocked', async () => {
    const page = await open([]);

    expect(hasText(page.root, 'No blocked numbers')).toBe(true);
  });

  it('finds a formatted phone by digits and keeps search available with no matches', async () => {
    const page = await open([{ id: 'b1', number: '+961 70 123 456', reason: 'Repeated calls', therapist: null, blocked_by: 'Admin One', blocked_at: 'Dec 13, 2026' }]);
    const input = byLabel(page.root, 'Search blocked numbers');
    await typeInto(input, '0000');
    expect(hasText(page.root, 'Repeated calls')).toBe(false);
    await typeInto(input, '70123456');
    expect(hasText(page.root, 'Repeated calls')).toBe(true);
  });

  it('shows the number, the reason, who and when', async () => {
    const page = await open([{ id: 'b1', number: '+961 70 123 456', reason: 'Spam calls', therapist: null, blocked_by: 'Admin One', blocked_at: 'Dec 13, 2026' }]);

    for (const text of ['+961 70 123 456', 'Spam calls', 'Admin One', 'Dec 13, 2026', 'All therapists']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'Unblock')).toBeTruthy();
  });

  it('adds a number with a scope and a reason (Phase 4.7)', async () => {
    const page = await renderPage(<BlockedNumbersPage />, { path: URL, panel: 'admin', routes: { [LIST]: { data: { numbers: [], therapists: [{ id: 't1', name: 'Dr. Maya Saab' }] } }, 'POST /admin/blocked-numbers': { data: { saved: true } } } as never });
    await waitFor(() => hasText(page.root, 'No blocked numbers'));

    await press(byRole(page.root, 'button', 'Block a number'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the block dialog');
    await typeInto(byLabel(dialog, /Phone number/), '+961 70 123 456');
    await choose(byLabel(dialog, /Blocked for/), 't1');
    await typeInto(byLabel(dialog, /Reason/), 'Repeated prank bookings');
    await press(byRole(dialog, 'button', 'Block a number'));

    await waitFor(() => page.api.calls('POST /admin/blocked-numbers').length === 1);
    expect(bodyOf(page.api.last('POST /admin/blocked-numbers'))).toEqual({ phone: '+961 70 123 456', therapist_id: 't1', reason: 'Repeated prank bookings' });
  });

  it('unblocks a number only after confirming (Phase 4.7)', async () => {
    const page = await renderPage(<BlockedNumbersPage />, { path: URL, panel: 'admin', routes: { [LIST]: { data: { numbers: [{ id: 'b1', number: '+961 70 123 456', reason: 'Spam calls', therapist: null, blocked_by: 'Admin One', blocked_at: 'Dec 13, 2026' }], therapists: [] } }, 'DELETE /admin/blocked-numbers/:id': { data: { saved: true } } } as never });

    await press(await waitFor(() => byRole(page.root, 'button', 'Unblock'), 'the row action'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'), 'the confirmation');
    expect(page.api.calls('DELETE /admin/blocked-numbers/:id')).toHaveLength(0);
    await press(byRole(dialog, 'button', 'Unblock'));

    await waitFor(() => page.api.calls('DELETE /admin/blocked-numbers/:id').length === 1);
    expect(page.api.last('DELETE /admin/blocked-numbers/:id')?.url).toBe('/admin/blocked-numbers/b1');
  });
});

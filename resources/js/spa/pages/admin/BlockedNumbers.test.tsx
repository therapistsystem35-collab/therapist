// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, flush, hasText, waitFor } from '@/test/dom';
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

  it('shows the number, the reason, who and when', async () => {
    const page = await open([{ id: 'b1', number: '+961 70 123 456', reason: 'Spam calls', therapist: null, blocked_by: 'Admin One', blocked_at: 'Dec 13, 2026' }]);

    for (const text of ['+961 70 123 456', 'Spam calls', 'Admin One', 'Dec 13, 2026', 'All therapists']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'Unblock')).toBeTruthy();
  });
});

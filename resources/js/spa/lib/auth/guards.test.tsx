// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { flush, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RequirePanel } from './guards';

let assign: ReturnType<typeof vi.fn>;

function me(panel: string | null) {
  return { data: { name: 'Rana Haddad', first_name: 'Rana', initials: 'RH', email: 'rana@example.com', role: 'therapist', panel, theme: null, inbox_channel: 'inbox', subscription: null } };
}

// panel: null, so the API client leaves the 401 to the guard instead of sending the page to login itself.
async function guarded(answer: unknown) {
  const page = await renderPage(
    <RequirePanel panel="physio">
      <p>Physio dashboard</p>
    </RequirePanel>,
    { panel: null, routes: { 'GET /me': answer } },
  );
  await flush();
  return page;
}

beforeEach(() => {
  assign = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign });
});

afterEach(() => vi.unstubAllGlobals());

describe('RequirePanel', () => {
  it('shows the panel to an account that belongs to it', async () => {
    const page = await guarded(me('physio'));

    expect(hasText(page.root, 'Physio dashboard')).toBe(true);
    expect(assign).not.toHaveBeenCalled();
  });

  it("sends another panel's account to its own panel, showing nothing", async () => {
    const page = await guarded(me('admin'));

    expect(hasText(page.root, 'Physio dashboard')).toBe(false);
    expect(assign).toHaveBeenCalledWith('/admin-dashboard');
  });

  it('sends an account without a panel, or a signed-out user, to login', async () => {
    const noPanel = await guarded(me(null));
    expect(hasText(noPanel.root, 'Physio dashboard')).toBe(false);
    expect(assign).toHaveBeenLastCalledWith('/login');
    noPanel.unmount();

    assign.mockClear();
    const signedOut = await guarded(reply(401, { message: 'Unauthenticated.' }));
    expect(hasText(signedOut.root, 'Physio dashboard')).toBe(false);
    expect(assign).toHaveBeenCalledWith('/login');
  });
});

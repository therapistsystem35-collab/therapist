// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../../lib/toast/toast';
import { LibraryPanel } from './ExercisesTab';

vi.mock('../../../lib/toast/toast', () => ({ toast: vi.fn(), clientToast: vi.fn() }));

describe('LibraryPanel', () => {
  it('turns the default library off from its switch', async () => {
    const page = await renderPage(<LibraryPanel enabled />, { routes: { 'PUT /physio/settings/library': { data: { library_enabled: false } } } });
    const toggle = byRole(page.root, 'switch', 'Use the default exercise library');
    expect(toggle?.getAttribute('aria-checked')).toBe('true');
    expect(document.getElementById(toggle!.getAttribute('aria-describedby')!)?.textContent).toBe('Show the built-in exercises alongside your own.');

    await press(toggle);

    await waitFor(() => page.api.calls('PUT /physio/settings/library').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/library'))).toEqual({ enabled: false });
  });

  it('asks to wait when the library switch is throttled', async () => {
    vi.mocked(toast).mockClear();
    const page = await renderPage(<LibraryPanel enabled />, { routes: { 'PUT /physio/settings/library': reply(429, { message: 'Too Many Attempts.' }) } });

    await press(byRole(page.root, 'switch', 'Use the default exercise library'));

    await waitFor(() => vi.mocked(toast).mock.calls.length === 1);
    expect(vi.mocked(toast).mock.calls[0][0]).toMatchObject({ body: 'Too many requests. Please wait a moment and try again.', status: 'danger' });
  });

  it('explains what the switch changes in three facts', async () => {
    const page = await renderPage(<LibraryPanel enabled />);

    expect(byRole(page.root, 'heading', 'How it works')).not.toBeNull();
    for (const text of ['Switched off', 'Never affected', 'Remembered', 'Your own exercises and existing patient sessions.']) {
      expect(hasText(page.root, text)).toBe(true);
    }
  });

  it('links to the exercise library', async () => {
    const page = await renderPage(<LibraryPanel enabled={false} />, { path: '/physio-dashboard/settings' });

    await press(byRole(page.root, 'link', 'Open exercise library'));
    expect(page.location().pathname).toBe('/physio-dashboard/exercises');
  });
});

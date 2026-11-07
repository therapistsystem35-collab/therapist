// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf } from '@/test/api';
import { byRole, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { LibraryPanel } from './ExercisesTab';

describe('LibraryPanel', () => {
  it('turns the default library off from its switch', async () => {
    const page = await renderPage(<LibraryPanel enabled />, { routes: { 'PUT /physio/settings/library': { data: { library_enabled: false } } } });
    const toggle = byRole(page.root, 'switch', 'Use the default exercise library');
    expect(toggle?.getAttribute('aria-checked')).toBe('true');

    await press(toggle);

    await waitFor(() => page.api.calls('PUT /physio/settings/library').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/library'))).toEqual({ enabled: false });
  });

  it('links to the exercise library', async () => {
    const page = await renderPage(<LibraryPanel enabled={false} />, { path: '/physio-dashboard/settings' });

    await press(byRole(page.root, 'link', 'Open exercise library'));
    expect(page.location().pathname).toBe('/physio-dashboard/exercises');
  });
});

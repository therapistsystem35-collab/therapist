// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ExerciseSharePage } from './ExerciseSharePage';

let assign: ReturnType<typeof vi.fn>;

const open = (answer: unknown) =>
  renderPage(<ExerciseSharePage />, { path: '/e/tok123', route: '/e/:token', panel: null, config: { appName: 'TheraLink' }, routes: { 'GET /e/tok123': answer } });

function steps(root: HTMLElement): string[] {
  return allByRole(root, 'listitem').map((item) => Array.from(item.children, (part) => part.textContent).join(' '));
}

beforeEach(() => {
  assign = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign });
});

afterEach(() => vi.unstubAllGlobals());

describe('ExerciseSharePage', () => {
  it('shows the exercise with numbered steps, and names the tab after it', async () => {
    const page = await open({ found: true, name: 'Wall squat', steps: ['Lean on the wall.', 'Bend the knees.'], has_media: false });
    await waitFor(() => hasText(page.root, 'Wall squat'));

    expect(steps(page.root)).toEqual(['1. Lean on the wall.', '2. Bend the knees.']);
    expect(document.title).toBe('Wall squat · TheraLink');
    expect(hasText(page.root, 'If pain gets worse, stop and call your therapist.')).toBe(true);
  });

  it('says the therapist will show it when there are no steps', async () => {
    const page = await open({ found: true, name: 'Hip hinge', steps: [], has_media: false });

    await waitFor(() => hasText(page.root, 'Your therapist will show you how to do this one.'));
  });

  it('shows the media with a download, and the steps under it', async () => {
    const page = await open({ found: true, name: 'Bridge', steps: ['Lift the hips.'], has_media: true });
    await waitFor(() => hasText(page.root, 'How to do it'));

    expect(page.root.querySelector('img[src="/e/tok123/media"]')).not.toBeNull();
    await press(byRole(page.root, 'button', 'Save to phone'));
    expect(assign).toHaveBeenCalledWith('/e/tok123/download');
    expect(steps(page.root)).toEqual(['1. Lift the hips.']);
  });

  it('shows the not-found page once the share was revoked', async () => {
    const page = await open({ found: false });

    await waitFor(() => hasText(page.root, 'Page not found'));
    expect(byRole(page.root, 'button', 'Save to phone')).toBeNull();
  });
});

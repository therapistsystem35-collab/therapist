// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TemplateGallery } from './TemplateGallery';

describe('template gallery (dev showcase)', () => {
  it('shows the six templates, each in the chosen Physio theme', async () => {
    const page = await renderPage(<TemplateGallery />, { path: '/_components' });

    for (const name of ['List', 'Detail', 'Form page', 'Settings', 'Overview', 'Workspace']) {
      expect(hasText(page.root, name)).toBe(true);
    }
    const frames = () => Array.from(page.root.querySelectorAll('[data-portal="physio"]'));
    expect(frames()).toHaveLength(6);
    expect(frames().every((frame) => frame.getAttribute('data-theme') === 'colored')).toBe(true);

    await press(byRole(page.root, 'radio', 'Dark'));
    expect(frames().every((frame) => frame.getAttribute('data-theme') === 'dark')).toBe(true);
    expect(allByRole(page.root, 'radio', 'White')).toHaveLength(1);
  });
});

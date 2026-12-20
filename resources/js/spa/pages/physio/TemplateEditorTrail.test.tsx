// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TemplateEditorPage } from './TemplateEditorPage';

describe('template editor', () => {
  it('registers a trail back to the templates list for the shell header', async () => {
    const page = await renderPage(<TemplateEditorPage />, { path: '/physio-dashboard/templates/create', panel: 'physio', routes: { 'GET /physio/templates/editor': reply(500, {}) } });
    await waitFor(() => byRole(page.root, 'alert'));

    expect(page.meta().breadcrumbs).toEqual([
      { url: '/physio-dashboard/templates', label: 'Templates' },
      { url: null, label: 'Create template' },
    ]);
  });
});

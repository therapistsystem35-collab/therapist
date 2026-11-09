// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PageMetaProvider, usePageMeta, type Breadcrumb } from '../../lib/shell/pageMeta';
import { PageBreadcrumb } from './PageBreadcrumb';

function Nested({ breadcrumbs }: { breadcrumbs: Breadcrumb[] }) {
  usePageMeta({ title: 'Page', breadcrumbs });
  return null;
}

const open = (breadcrumbs: Breadcrumb[]) =>
  renderPage(
    <PageMetaProvider>
      <PageBreadcrumb />
      <Nested breadcrumbs={breadcrumbs} />
    </PageMetaProvider>,
    { path: '/admin-dashboard/therapist-details', panel: 'admin' },
  );

describe('PageBreadcrumb', () => {
  it('shows the trail a nested page declares, with the parent as a link back', async () => {
    const page = await open([{ url: '/admin-dashboard/therapists', label: 'Therapists' }, { url: null, label: 'Dr. Maya Saab' }]);

    const parent = await waitFor(() => byRole(page.root, 'link', 'Therapists'));
    expect(page.root.querySelector('[aria-current="page"]')?.textContent).toBe('Dr. Maya Saab');

    await press(parent);
    expect(page.location().pathname).toBe('/admin-dashboard/therapists');
  });

  it('shows nothing on a top-level page', async () => {
    const page = await open([{ url: null, label: 'Therapists' }]);

    expect(page.root.querySelector('[data-page-breadcrumb]')).toBeNull();
  });
});

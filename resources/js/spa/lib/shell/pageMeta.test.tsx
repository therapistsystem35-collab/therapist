// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { documentTitle, headerCrumbs, usePageMeta, type PageMeta } from './pageMeta';

function Titled({ meta }: { meta: PageMeta }) {
  usePageMeta(meta);
  return null;
}

describe('headerCrumbs', () => {
  it('uses the page breadcrumbs when it has some', () => {
    const breadcrumbs = [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: null, label: 'Rana' },
    ];
    expect(headerCrumbs({ title: 'Rana', breadcrumbs }, 'Physio')).toEqual(breadcrumbs);
  });

  it('falls back to one crumb: the title, else the panel label', () => {
    expect(headerCrumbs({ title: '  Patients ', breadcrumbs: [] }, 'Physio')).toEqual([{ url: null, label: 'Patients' }]);
    expect(headerCrumbs({ title: '   ' }, 'Physio')).toEqual([{ url: null, label: 'Physio' }]);
    expect(headerCrumbs({}, 'Admin')).toEqual([{ url: null, label: 'Admin' }]);
  });

  it("keeps the panel label when the page draws its own trail (header: 'panel'), whatever the title", () => {
    expect(headerCrumbs({ title: 'Rana', header: 'panel' }, 'Physio')).toEqual([{ url: null, label: 'Physio' }]);
    expect(documentTitle('Rana', 'TheraLink')).toBe('Rana - TheraLink');
  });
});

describe('documentTitle', () => {
  it('puts the brand after the title, and stands alone without one', () => {
    expect(documentTitle(' Patients ', 'TheraLink')).toBe('Patients - TheraLink');
    expect(documentTitle('', 'TheraLink')).toBe('TheraLink');
    expect(documentTitle(undefined, 'TheraLink')).toBe('TheraLink');
  });
});

describe('usePageMeta', () => {
  it('registers the page meta and clears it when the page goes', async () => {
    const page = await renderPage(<Titled meta={{ title: 'Patients', breadcrumbs: [{ url: null, label: 'Patients' }] }} />, {
      path: '/physio-dashboard/patients',
    });
    expect(page.meta()).toEqual({ title: 'Patients', breadcrumbs: [{ url: null, label: 'Patients' }] });

    await page.visit('/somewhere-else');
    expect(page.meta()).toEqual({});
  });
});

// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Breadcrumb } from './Breadcrumb';

const trail = [
  { label: 'Patients', url: '/physio-dashboard/patients' },
  { label: 'Rana Haddad', url: '/physio-dashboard/patients/abc' },
  { label: 'Cases', url: '/physio-dashboard/patients/abc/cases' },
  { label: 'Knee pain', url: '/physio-dashboard/patients/abc/cases/def' },
  { label: 'Session 3' },
];

function current(root: ParentNode): Element | null {
  return root.querySelector('[aria-current="page"]');
}

/** The ancestor links (the current page is a disabled role="link" too). */
function ancestors(root: ParentNode): string[] {
  return allByRole(root, 'link')
    .filter((link) => link.getAttribute('aria-current') !== 'page')
    .map((link) => link.textContent ?? '');
}

describe('Breadcrumb', () => {
  it('links the ancestors in the panel and marks the item without a url as the current page', async () => {
    const page = await renderPage(<Breadcrumb items={trail.slice(0, 2).concat({ label: 'Edit' })} />, { path: '/physio-dashboard' });

    expect(current(page.root)?.textContent).toBe('Edit');
    await press(byRole(page.root, 'link', 'Rana Haddad'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/abc');
  });

  it('collapses the middle into an ellipsis past maxVisible, the ellipsis taking one slot', async () => {
    const page = await renderPage(<Breadcrumb items={trail} maxVisible={4} />);

    expect(ancestors(page.root)).toEqual(['Patients', 'Knee pain']);
    expect(hasText(page.root, 'Rana Haddad')).toBe(false);
    expect(hasText(page.root, 'Cases')).toBe(false);
    expect(current(page.root)?.textContent).toBe('Session 3');
  });

  it('shows every crumb without maxVisible or with one under 3', async () => {
    const page = await renderPage(<Breadcrumb items={trail} maxVisible={2} />);

    expect(ancestors(page.root)).toHaveLength(4);
  });

  it('keeps the full label in the title when truncating', async () => {
    const page = await renderPage(<Breadcrumb items={trail.slice(3)} truncate />);

    expect(byRole(page.root, 'link', 'Knee pain')?.getAttribute('title')).toBe('Knee pain');
    expect(current(page.root)?.getAttribute('title')).toBe('Session 3');
  });

  it('draws the in-page record trail with "/" between crumbs, every crumb shown, ancestors linking in the panel', async () => {
    const page = await renderPage(<Breadcrumb appearance="page" items={[trail[0], { label: 'Rana Haddad' }]} truncate />, { path: '/physio-dashboard' });

    const nav = byRole(page.root, 'navigation');
    expect(nav?.textContent).toBe('Patients/Rana Haddad');
    expect(current(page.root)?.getAttribute('title')).toBe('Rana Haddad');
    await press(byRole(page.root, 'link', 'Patients'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients');
  });
});

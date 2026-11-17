// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RowActions } from './RowActions';

async function openMenu(page: { root: HTMLElement }, name: string) {
  await key(byRole(page.root, 'button', name), 'Enter');
  return waitFor(() => byRole(page.root, 'menu'), 'the actions menu');
}

describe('RowActions', () => {
  it('names every control after the row, so a screen reader can tell rows apart', async () => {
    const page = await renderPage(
      <RowActions label="Ali Haddad" primary={{ label: 'View', icon: <span /> , onSelect: () => undefined }} items={[{ label: 'Edit', onSelect: () => undefined }]} />,
      { panel: null },
    );

    expect(byRole(page.root, 'button', 'View: Ali Haddad')).not.toBeNull();
    expect(byRole(page.root, 'button', 'More actions for Ali Haddad')).not.toBeNull();
  });

  it('runs the inline action, and links when it is a link', async () => {
    const onSelect = vi.fn();
    const page = await renderPage(<RowActions label="Ali" primary={{ label: 'Edit', icon: <span />, onSelect }} />, { panel: null });

    await press(byRole(page.root, 'button', 'Edit: Ali'));
    expect(onSelect).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', /More actions/)).toBeNull();
    page.unmount();

    const link = await renderPage(<RowActions label="Ali" primary={{ label: 'View', icon: <span />, to: '/admin-dashboard/therapist-details?therapist_id=1' }} />, { panel: 'admin' });
    expect(byRole(link.root, 'link', 'View: Ali')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=1');
  });

  it('opens an external item in a new tab as a real link', async () => {
    const page = await renderPage(<RowActions label="Ali" items={[{ label: 'View on site', href: 'https://example.test/post' }]} />, { panel: null });

    const menu = await openMenu(page, 'More actions for Ali');
    const link = byRole(menu, 'menuitem', 'View on site')?.closest('a') ?? menu.querySelector('a');
    expect(link?.getAttribute('href')).toBe('https://example.test/post');
    expect(link?.getAttribute('target')).toBe('_blank');
    expect(link?.getAttribute('rel')).toBe('noreferrer');
  });

  it('puts destructive items last, after a separator, however they were listed', async () => {
    const page = await renderPage(
      <RowActions
        label="Ali"
        items={[
          { label: 'Delete', tone: 'danger', onSelect: () => undefined },
          { label: 'Edit', onSelect: () => undefined },
          { label: 'Archive', onSelect: () => undefined },
        ]}
      />,
      { panel: null },
    );

    const menu = await openMenu(page, 'More actions for Ali');
    expect(allByRole(menu, 'menuitem').map((item) => item.textContent)).toEqual(['Edit', 'Archive', 'Delete']);
    expect(allByRole(menu, 'separator')).toHaveLength(1);
  });

  it('runs a menu item, and does not run a disabled one', async () => {
    const edit = vi.fn();
    const remove = vi.fn();
    const page = await renderPage(
      <RowActions label="Ali" items={[{ label: 'Edit', onSelect: edit }, { label: 'Delete', tone: 'danger', disabled: true, title: 'Has open cases', onSelect: remove }]} />,
      { panel: null },
    );

    const menu = await openMenu(page, 'More actions for Ali');
    await press(byRole(menu, 'menuitem', 'Delete'));
    expect(remove).not.toHaveBeenCalled();

    await press(byRole(menu, 'menuitem', 'Edit'));
    expect(edit).toHaveBeenCalledTimes(1);
  });

  it('has no menu when there are no menu items', async () => {
    const page = await renderPage(<RowActions label="Ali" primary={{ label: 'View', onSelect: () => undefined }} />, { panel: null });

    expect(byRole(page.root, 'button', 'View')).not.toBeNull();
    expect(byRole(page.root, 'button', /More actions/)).toBeNull();
  });
  it('draws two outlined inline actions, each named after the row, a link and a button', async () => {
    const onEdit = vi.fn();
    const page = await renderPage(
      <RowActions
        variant="outlined"
        label="Knee sprain"
        primary={{ label: 'Edit case', icon: <span />, title: 'Edit case', onSelect: onEdit }}
        secondary={{ label: 'View case details', icon: <span />, tone: 'view', to: '/physio-dashboard/patients/case?case_id=1' }}
      />,
      { path: '/physio-dashboard/patients/profile' },
    );

    const edit = byRole(page.root, 'button', 'Edit case: Knee sprain');
    const view = byRole(page.root, 'link', 'View case details: Knee sprain');
    expect(edit?.getAttribute('title')).toBe('Edit case');
    expect(view?.getAttribute('href')).toBe('/physio-dashboard/patients/case?case_id=1');
    expect(byRole(page.root, 'button', /More actions/)).toBeNull();

    await press(edit);
    expect(onEdit).toHaveBeenCalledTimes(1);
    await press(view);
    expect(page.location().pathname).toBe('/physio-dashboard/patients/case');
  });

  it('draws only the second action when the first is left out, and never draws a second one by default', async () => {
    const outlined = await renderPage(
      <RowActions variant="outlined" label="Old case" secondary={{ label: 'View', icon: <span />, tone: 'view', onSelect: () => undefined }} />,
      { panel: null },
    );
    expect(allByRole(outlined.root, 'button').map((button) => button.getAttribute('aria-label'))).toEqual(['View: Old case']);
    outlined.unmount();

    const ghost = await renderPage(
      <RowActions label="Ali" primary={{ label: 'Edit', icon: <span />, onSelect: () => undefined }} secondary={{ label: 'View', icon: <span />, onSelect: () => undefined }} />,
      { panel: null },
    );
    expect(byRole(ghost.root, 'button', 'Edit: Ali')).not.toBeNull();
    expect(byRole(ghost.root, 'button', 'View: Ali')).toBeNull();
  });

  it('draws further outlined squares from `more`, the danger one red, in order', async () => {
    const onDelete = vi.fn();
    const page = await renderPage(
      <RowActions
        variant="outlined"
        label="scan.pdf"
        primary={{ label: 'Download', icon: <span />, tone: 'view', onSelect: () => undefined }}
        secondary={{ label: 'Edit', icon: <span />, tone: 'view', onSelect: () => undefined }}
        more={[{ label: 'Delete', icon: <span />, tone: 'danger', onSelect: onDelete }]}
      />,
      { panel: null },
    );

    expect(allByRole(page.root, 'button').map((button) => button.getAttribute('aria-label'))).toEqual(['Download: scan.pdf', 'Edit: scan.pdf', 'Delete: scan.pdf']);
    const remove = byRole(page.root, 'button', 'Delete: scan.pdf');
    expect(remove?.className).toContain('text-destructive');
    await press(remove);
    expect(onDelete).toHaveBeenCalledTimes(1);
  });
});

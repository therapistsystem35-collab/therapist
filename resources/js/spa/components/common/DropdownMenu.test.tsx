// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from './Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem, DropdownMenuRadioGroup, DropdownMenuSeparator } from './DropdownMenu';
import { PanelLink } from '@/lib/navigation/PanelLink';

async function openMenu(root: HTMLElement) {
  await key(byRole(root, 'button', 'Options'), 'Enter');
  return waitFor(() => byRole(root, 'menu', 'Patient options'), 'the menu');
}

function Menu({ onEdit, onArchive, onTheme }: { onEdit?: () => void; onArchive?: () => void; onTheme?: (theme: string) => void }) {
  return (
    <DropdownMenu trigger={<Button>Options</Button>} label="Patient options">
      <DropdownMenuItem onSelect={onEdit}>Edit</DropdownMenuItem>
      <DropdownMenuItem onSelect={onArchive} disabled title="Patients with open cases cannot be archived">
        Archive
      </DropdownMenuItem>
      <DropdownMenuLinkItem>
        <PanelLink to="/physio-dashboard/patients/abc/cases">Open cases</PanelLink>
      </DropdownMenuLinkItem>
      <DropdownMenuSeparator />
      <DropdownMenuRadioGroup label="Theme" value="white" options={[{ value: 'white', label: 'White' }, { value: 'dark', label: 'Dark' }]} onChange={(theme) => onTheme?.(theme)} />
    </DropdownMenu>
  );
}

describe('DropdownMenu', () => {
  it('runs an item and closes', async () => {
    const onEdit = vi.fn();
    const page = await renderPage(<Menu onEdit={onEdit} />);
    const menu = await openMenu(page.root);

    await press(byRole(menu, 'menuitem', 'Edit'));
    expect(onEdit).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'menu')).toBeNull();
  });

  it('does not run a disabled item, and says why', async () => {
    const onArchive = vi.fn();
    const page = await renderPage(<Menu onArchive={onArchive} />);
    const menu = await openMenu(page.root);
    const archive = byRole(menu, 'menuitem', 'Archive');

    expect(archive?.getAttribute('aria-disabled')).toBe('true');
    expect(archive?.getAttribute('title')).toBe('Patients with open cases cannot be archived');
    await press(archive);
    expect(onArchive).not.toHaveBeenCalled();
  });

  it('keeps a link item a link that routes', async () => {
    const page = await renderPage(<Menu />, { path: '/physio-dashboard/patients' });
    const menu = await openMenu(page.root);

    await press(byRole(menu, 'menuitem', 'Open cases'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/abc/cases');
  });

  it('picks one option of a radio group', async () => {
    const onTheme = vi.fn();
    const page = await renderPage(<Menu onTheme={onTheme} />);
    const menu = await openMenu(page.root);

    expect(byRole(menu, 'menuitemradio', 'White')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(menu, 'menuitemradio', 'Dark'));
    expect(onTheme).toHaveBeenCalledWith('dark');
  });

  it('draws the physio appearance and its danger item', async () => {
    const page = await renderPage(
      <DropdownMenu trigger={<Button>Options</Button>} label="Patient options" appearance="physio">
        <DropdownMenuItem>Edit</DropdownMenuItem>
        <DropdownMenuItem tone="danger">Delete</DropdownMenuItem>
      </DropdownMenu>,
    );
    const menu = await openMenu(page.root);

    expect(menu.className).toContain('min-w-[11.5rem]');
    expect(byRole(menu, 'menuitem', 'Edit')?.className).toContain('text-[13px]');
    expect(byRole(menu, 'menuitem', 'Delete')?.className).toContain('text-physio-danger');
  });

  it('leaves the default appearance as it was', async () => {
    const page = await renderPage(<Menu />);
    const menu = await openMenu(page.root);

    expect(menu.className).toContain('min-w-56');
    expect(byRole(menu, 'menuitem', 'Edit')?.className).not.toContain('text-[13px]');
  });
});


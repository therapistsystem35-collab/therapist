// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { DropdownMenuItem } from '@/components/common/DropdownMenu';
import { byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ModalKebabMenu } from './ModalKebabMenu';

describe('ModalKebabMenu', () => {
  it('opens a menu of its items from the labelled trigger', async () => {
    const onDelete = vi.fn();
    const page = await renderPage(
      <ModalKebabMenu label="Appointment actions">
        <DropdownMenuItem tone="danger" onSelect={onDelete}>Delete</DropdownMenuItem>
      </ModalKebabMenu>,
      { panel: null },
    );

    await key(byRole(page.root, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the menu');
    await press(byRole(menu, 'menuitem', 'Delete'));
    expect(onDelete).toHaveBeenCalledTimes(1);
  });

  it('disables the trigger while disabled', async () => {
    const page = await renderPage(<ModalKebabMenu label="Appointment actions" disabled><DropdownMenuItem>Delete</DropdownMenuItem></ModalKebabMenu>, { panel: null });

    expect((byRole(page.root, 'button', 'Appointment actions') as HTMLButtonElement).disabled).toBe(true);
  });
});

// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CommandPalette, type CommandPaletteItem } from './CommandPalette';

const items: CommandPaletteItem[] = [
  { key: 'dashboard', label: 'Dashboard' },
  { key: 'patients', label: 'Patients', group: 'Clinic' },
  { key: 'appointments', label: 'Appointments', group: 'Clinic' },
  { key: 'income', label: 'Income', group: 'Finance' },
  { key: 'expenses', label: 'Expenses', group: 'Finance' },
];

function Jump({ onSelect }: { onSelect: (item: CommandPaletteItem) => void }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}>
        Jump to page
      </button>
      <CommandPalette open={open} onOpenChange={setOpen} items={items} onSelect={onSelect} title="Go to" placeholder="Search pages" />
    </>
  );
}

async function openPalette(root: HTMLElement) {
  await press(byRole(root, 'button', 'Jump to page'));
  return waitFor(() => root.querySelector<HTMLElement>('input[placeholder="Search pages"]'), 'the palette');
}

function labels(root: HTMLElement): string[] {
  return allByRole(root, 'option').map((option) => option.textContent ?? '');
}

describe('CommandPalette', () => {
  it('lists every page in its order, grouped', async () => {
    const page = await renderPage(<Jump onSelect={() => undefined} />);
    await openPalette(page.root);

    expect(labels(page.root)).toEqual(['Dashboard', 'Patients', 'Appointments', 'Income', 'Expenses']);
    expect(hasText(byRole(page.root, 'dialog')!, 'Clinic')).toBe(true);
  });

  it('matches the label or the group, without reordering', async () => {
    const page = await renderPage(<Jump onSelect={() => undefined} />);
    const search = await openPalette(page.root);

    await typeInto(search, 'finance');
    expect(labels(page.root)).toEqual(['Income', 'Expenses']);

    await typeInto(search, ' PAT ');
    expect(labels(page.root)).toEqual(['Patients']);

    await typeInto(search, 'nothing here');
    expect(labels(page.root)).toEqual([]);
    expect(hasText(page.root, 'No results')).toBe(true);
  });

  it('closes on a pick, and opens again with an empty search', async () => {
    const onSelect = vi.fn();
    const page = await renderPage(<Jump onSelect={onSelect} />);
    const search = await openPalette(page.root);

    await typeInto(search, 'inc');
    await key(search, 'Enter');
    expect(onSelect).toHaveBeenCalledWith(items[3]);
    expect(byRole(page.root, 'dialog')).toBeNull();

    await openPalette(page.root);
    expect(labels(page.root)).toHaveLength(5);
  });
});

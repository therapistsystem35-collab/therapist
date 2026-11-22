// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from './Button';
import { DetailHeader } from './layout/DetailHeader';
import { List, ListRow } from './List';

describe('ListRow', () => {
  it('keeps its actions outside the row button, so Pin never opens the row', async () => {
    const open = vi.fn();
    const pin = vi.fn();
    const page = await renderPage(
      <List label="Patients">
        <ListRow title="Rana Haddad" meta="+961 3 123 456" onClick={open} actions={<Button size="sm" onClick={pin}>Pin</Button>} />
      </List>,
      { panel: null },
    );

    expect(page.root.querySelector('button button')).toBeNull();
    await press(byRole(page.root, 'button', 'Pin'));
    expect(pin).toHaveBeenCalledTimes(1);
    expect(open).not.toHaveBeenCalled();

    await press(byRole(page.root, 'button', /Rana Haddad/));
    expect(open).toHaveBeenCalledTimes(1);
  });

  it('draws a status slot under the meta only when given one', async () => {
    const page = await renderPage(
      <List label="Patients">
        <ListRow title="Rana Haddad" meta="+961 3 123 456" status={<span>Active</span>} />
        <ListRow title="Omar Saad" meta="+961 3 555 555" />
      </List>,
      { panel: null },
    );

    expect(page.root.querySelectorAll('[data-slot="list-row-status"]')).toHaveLength(1);
    expect(page.root.querySelector('[data-slot="list-row-status"]')?.textContent).toBe('Active');
  });
});

describe('DetailHeader', () => {
  it('accepts block content as meta without putting it in a paragraph', async () => {
    const page = await renderPage(<DetailHeader title="Rana Haddad" meta={<div>File 12 · Active</div>} />, { panel: null });

    expect(byRole(page.root, 'heading', 'Rana Haddad')).not.toBeNull();
    expect(page.root.querySelector('p div')).toBeNull();
  });
});

// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, key, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from './Button';
import { Drawer } from './Drawer';

describe('Drawer', () => {
  it('shows the subtitle and the footer, and closes from ×', async () => {
    const onClose = vi.fn();
    const page = await renderPage(
      <Drawer open title="Contact message" subtitle="From Rana, 2 days ago" onClose={onClose} footer={<Button>Delete</Button>}>
        <p>Hello</p>
      </Drawer>,
      { panel: null },
    );

    const dialog = byRole(page.root, 'dialog', /Contact message/);
    expect(dialog).not.toBeNull();
    expect(hasText(page.root, 'From Rana, 2 days ago')).toBe(true);
    expect(byRole(page.root, 'button', 'Delete')).not.toBeNull();

    await press(byRole(page.root, 'button', 'Close'));
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('stays open while locked: × is disabled and Esc does nothing', async () => {
    const onClose = vi.fn();
    const page = await renderPage(
      <Drawer open locked title="Contact message" onClose={onClose}>
        <p>Saving</p>
      </Drawer>,
      { panel: null },
    );

    const close = byRole(page.root, 'button', 'Close') as HTMLButtonElement | null;
    expect(close?.disabled).toBe(true);
    await key(byRole(page.root, 'dialog'), 'Escape');
    expect(onClose).not.toHaveBeenCalled();
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('closes on Esc when not locked', async () => {
    const onClose = vi.fn();
    const page = await renderPage(
      <Drawer open title="Contact message" onClose={onClose}>
        <p>Hello</p>
      </Drawer>,
      { panel: null },
    );

    await key(byRole(page.root, 'dialog'), 'Escape');
    expect(onClose).toHaveBeenCalledTimes(1);
  });
});

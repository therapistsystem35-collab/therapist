// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DevicesRevokeConfirmModal } from './DevicesRevokeConfirmModal';

function dialogText(root: HTMLElement): string {
  return (byRole(root, 'alertdialog')?.textContent ?? '').replace(/\s+/g, ' ');
}

describe('DevicesRevokeConfirmModal', () => {
  it('names the device and logs it out on confirm', async () => {
    const onConfirm = vi.fn();
    const page = await renderPage(<DevicesRevokeConfirmModal open submitting={false} pendingRevokeLabel="Chrome on Windows" onCancel={() => undefined} onConfirm={onConfirm} />);

    expect(dialogText(page.root)).toContain('Chrome on Windows?');
    await press(byRole(page.root, 'button', 'Log out device'));
    expect(onConfirm).toHaveBeenCalledTimes(1);
  });

  it('falls back to "this device", and blocks the buttons while logging out', async () => {
    const onCancel = vi.fn();
    const page = await renderPage(<DevicesRevokeConfirmModal open submitting pendingRevokeLabel={null} onCancel={onCancel} onConfirm={() => undefined} />);

    expect(dialogText(page.root)).toContain('this device?');
    expect(byRole(page.root, 'button', 'Logging out…')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(page.root, 'button', 'Cancel'));
    expect(onCancel).not.toHaveBeenCalled();
  });
});

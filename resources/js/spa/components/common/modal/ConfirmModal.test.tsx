// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, hasText, key, press, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ConfirmModal, type ConfirmModalProps } from './ConfirmModal';

async function confirm(props: Partial<ConfirmModalProps> = {}) {
  const onClose = vi.fn();
  const onConfirm = vi.fn();
  const page = await renderPage(
    <ConfirmModal title="Delete patient?" subtitle="This cannot be undone." open onClose={onClose} onConfirm={onConfirm} confirmLabel="Delete" variant="danger" {...props}>
      <p>Rana Haddad and her cases will be removed.</p>
    </ConfirmModal>,
  );
  return { page, onClose, onConfirm, dialog: () => byRole(page.root, 'alertdialog') };
}

describe('ConfirmModal', () => {
  it('shows the title, subtitle and body', async () => {
    const { dialog } = await confirm();

    expect(dialog()).not.toBeNull();
    expect(hasText(dialog()!, 'Delete patient?')).toBe(true);
    expect(hasText(dialog()!, 'This cannot be undone.')).toBe(true);
    expect(hasText(dialog()!, 'Rana Haddad and her cases will be removed.')).toBe(true);
  });

  it('confirms without closing: the caller closes after its action', async () => {
    const { page, onClose, onConfirm } = await confirm();

    await press(byRole(page.root, 'button', 'Delete'));
    expect(onConfirm).toHaveBeenCalledTimes(1);
    expect(onClose).not.toHaveBeenCalled();
  });

  it('can drop Cancel for a one-button notice, focusing Confirm', async () => {
    const { page, onClose, dialog } = await confirm({ hideCancel: true, confirmLabel: 'Got it' });

    expect(byRole(page.root, 'button', 'Cancel')).toBeNull();
    expect(document.activeElement).toBe(byRole(page.root, 'button', 'Got it'));
    await key(dialog(), 'Escape');
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('closes from Cancel, the close button and Escape', async () => {
    const { page, onClose, dialog } = await confirm();

    await press(byRole(page.root, 'button', 'Cancel'));
    await press(byRole(page.root, 'button', 'Close'));
    await key(dialog(), 'Escape');

    expect(onClose).toHaveBeenCalledTimes(3);
  });

  it('while busy or locked, shows the busy label and blocks every way out', async () => {
    for (const props of [{ busy: true }, { locked: true }]) {
      const { page, onClose, onConfirm, dialog } = await confirm({ ...props, busyLabel: 'Deleting…' });

      const busy = byRole(page.root, 'button', 'Deleting…');
      expect(busy?.hasAttribute('disabled')).toBe(true);
      expect(byRole(page.root, 'button', 'Cancel')?.hasAttribute('disabled')).toBe(true);
      expect(byRole(page.root, 'button', 'Close')?.hasAttribute('disabled')).toBe(true);

      await press(busy);
      await key(dialog(), 'Escape');
      expect(onConfirm).not.toHaveBeenCalled();
      expect(onClose).not.toHaveBeenCalled();
      page.unmount();
    }
  });

  it('keeps Confirm off while confirmDisabled, and has no Confirm without onConfirm', async () => {
    const disabled = await confirm({ confirmDisabled: true });
    expect(byRole(disabled.page.root, 'button', 'Delete')?.hasAttribute('disabled')).toBe(true);
    disabled.page.unmount();

    const alert = await confirm({ onConfirm: undefined, cancelLabel: 'OK' });
    expect(byRole(alert.page.root, 'button', 'Delete')).toBeNull();
    expect(byRole(alert.page.root, 'button', 'OK')).not.toBeNull();
  });

  it('renders nothing while closed', async () => {
    const { dialog } = await confirm({ open: false });

    expect(dialog()).toBeNull();
  });

  it('with requireText, keeps Confirm disabled until the word is typed exactly, and shows the impact', async () => {
    const { page, onConfirm, dialog } = await confirm({
      requireText: { word: 'DELETE', prompt: 'Type DELETE to confirm', label: 'Confirmation word' },
      impact: <p>12 sessions and 3 notes will be removed.</p>,
    });

    expect(hasText(dialog()!, '12 sessions and 3 notes will be removed.')).toBe(true);
    expect(hasText(dialog()!, 'Type DELETE to confirm')).toBe(true);
    expect((byRole(page.root, 'button', 'Delete') as HTMLButtonElement).disabled).toBe(true);

    await typeInto(byLabel(page.root, 'Confirmation word'), 'delete');
    expect((byRole(page.root, 'button', 'Delete') as HTMLButtonElement).disabled).toBe(true);

    await typeInto(byLabel(page.root, 'Confirmation word'), 'DELETE');
    await press(byRole(page.root, 'button', 'Delete'));
    expect(onConfirm).toHaveBeenCalledTimes(1);
  });

  it('has no typed field and no impact box by default', async () => {
    const { dialog } = await confirm();

    expect(dialog()!.querySelector('input')).toBeNull();
    expect(dialog()!.querySelector('[data-slot="confirm-impact"]')).toBeNull();
  });
});

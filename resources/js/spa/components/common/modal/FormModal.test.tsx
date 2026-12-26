// @vitest-environment jsdom
import type { FormEvent } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, press, submit, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FormModal } from './FormModal';

function modal(props: { formId?: string; onSubmit?: () => void; onFormSubmit: () => void }) {
  const handle = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    props.onFormSubmit();
  };

  return (
    <FormModal title="Edit patient" open onClose={() => undefined} submitLabel="Save" formId={props.formId} onSubmit={props.onSubmit}>
      <form id="edit-patient" onSubmit={handle}>
        <label>
          Name
          <input name="name" defaultValue="Rana" />
        </label>
      </form>
    </FormModal>
  );
}

describe('FormModal', () => {
  it('submits the page form from the footer button when formId is set, and skips onSubmit', async () => {
    const onSubmit = vi.fn();
    const onFormSubmit = vi.fn();
    const page = await renderPage(modal({ formId: 'edit-patient', onSubmit, onFormSubmit }), { panel: null });

    const save = byRole(page.root, 'button', 'Save');
    expect(save?.getAttribute('type')).toBe('submit');
    expect(save?.getAttribute('form')).toBe('edit-patient');

    await press(save);
    expect(onFormSubmit).toHaveBeenCalledTimes(1);
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it('takes the same path for Enter in a field (implicit submission is requestSubmit)', async () => {
    const onFormSubmit = vi.fn();
    const page = await renderPage(modal({ formId: 'edit-patient', onFormSubmit }), { panel: null });

    await submit(byLabel(page.root, 'Name')?.closest('form'));
    expect(onFormSubmit).toHaveBeenCalledTimes(1);
  });

  it('keeps calling onSubmit from the footer when there is no formId', async () => {
    const onSubmit = vi.fn();
    const onFormSubmit = vi.fn();
    const page = await renderPage(modal({ onSubmit, onFormSubmit }), { panel: null });

    const save = byRole(page.root, 'button', 'Save');
    expect(save?.getAttribute('type')).toBe('button');

    await press(save);
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(onFormSubmit).not.toHaveBeenCalled();
  });

  it('closes an edited form straight through onClose with confirmDiscard={false} (the modal keeps its own draft)', async () => {
    const onClose = vi.fn();
    const page = await renderPage(
      <FormModal title="Edit patient" open onClose={onClose} confirmDiscard={false} submitLabel="Save">
        <label>
          Name
          <input name="name" />
        </label>
      </FormModal>,
      { panel: null },
    );

    await typeInto(byLabel(page.root, 'Name'), 'Rana');
    await press(byRole(page.root, 'button', 'Close'));
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', 'Keep editing')).toBeNull();
  });

  describe('footerCancel', () => {
    function withFooter(onClose: () => void, footerCancel?: boolean) {
      return (
        <FormModal title="Find patient" open onClose={onClose} footer={<button type="button">Search</button>} footerCancel={footerCancel}>
          <label>
            Name
            <input name="name" />
          </label>
        </FormModal>
      );
    }

    it('shows the kit Cancel before a custom footer, closing a clean form at once', async () => {
      const onClose = vi.fn();
      const page = await renderPage(withFooter(onClose, true), { panel: null });

      expect(byRole(page.root, 'button', 'Search')).not.toBeNull();
      await press(byRole(page.root, 'button', 'Cancel'));
      expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('asks before discarding an edited form', async () => {
      const onClose = vi.fn();
      const page = await renderPage(withFooter(onClose, true), { panel: null });

      await typeInto(byLabel(page.root, 'Name'), 'Rana');
      await press(byRole(page.root, 'button', 'Cancel'));
      expect(onClose).not.toHaveBeenCalled();
      expect(byRole(page.root, 'button', 'Keep editing')).not.toBeNull();
    });

    it('renders no Cancel without the prop', async () => {
      const page = await renderPage(withFooter(() => undefined), { panel: null });

      expect(byRole(page.root, 'button', 'Search')).not.toBeNull();
      expect(byRole(page.root, 'button', 'Cancel')).toBeNull();
    });
  });

  describe('frame="physio"', () => {
    function physio(props: { size?: 'detail' | 'form'; mobileFullScreen?: boolean } = {}) {
      return (
        <FormModal title="Appointment" subtitle="Mon" open onClose={() => undefined} frame="physio" submitLabel="Save" {...props}>
          <p>Body</p>
        </FormModal>
      );
    }

    it('names the close button "Close" and uses the physio header and unpadded body', async () => {
      const page = await renderPage(physio(), { panel: null });
      const dialog = byRole(page.root, 'dialog');
      const body = page.root.querySelector('[data-modal-body]');

      expect(byRole(page.root, 'button', 'Close')).not.toBeNull();
      expect(dialog?.querySelector('.bg-modal-header')).not.toBeNull();
      expect(body?.className).not.toMatch(/(?:^|\s)(?:p|px|py)-/);
      expect(dialog?.className).toContain('rounded-modal');
    });

    it('takes the detail and form sizes', async () => {
      const detail = await renderPage(physio({ size: 'detail' }), { panel: null });
      expect(byRole(detail.root, 'dialog')?.className).toContain('sm:max-w-[620px]');
      detail.unmount();

      const form = await renderPage(physio({ size: 'form' }), { panel: null });
      expect(byRole(form.root, 'dialog')?.className).toContain('sm:max-w-[680px]');
    });

    it('goes full screen below lg only with mobileFullScreen', async () => {
      const page = await renderPage(physio({ mobileFullScreen: true }), { panel: null });
      expect(byRole(page.root, 'dialog')?.className).toContain('max-lg:h-dvh');
      page.unmount();

      const plain = await renderPage(physio(), { panel: null });
      expect(byRole(plain.root, 'dialog')?.className).not.toContain('max-lg:h-dvh');
    });

    it('keeps the default frame as before', async () => {
      const page = await renderPage(modal({ formId: 'edit-patient', onFormSubmit: () => undefined }), { panel: null });

      expect(byRole(page.root, 'dialog')?.className).toContain('rounded-lg');
      expect(byRole(page.root, 'dialog')?.className).not.toContain('rounded-modal');
    });
  });
  describe('opt-in class props', () => {
    const body = () => document.body.innerHTML.replace(/(?:radix-|:r)[\w:-]*/g, 'ID');
    const withProps = (extra: Record<string, string | undefined>) => (
      <FormModal title="Edit patient" open onClose={() => undefined} submitLabel="Save" onSubmit={() => undefined} {...extra}>
        <p>Body</p>
      </FormModal>
    );

    it('renders identical DOM when the props are undefined', async () => {
      const plain = await renderPage(withProps({}), { panel: null });
      const before = body();
      plain.unmount();

      const undef = await renderPage(withProps({ contentClassName: undefined, bodyClassName: undefined, footerClassName: undefined, overlayClassName: undefined }), { panel: null });
      expect(body()).toBe(before);
      undef.unmount();
    });

    it('adds the classes on content, body, footer and overlay, merged last', async () => {
      const page = await renderPage(withProps({ contentClassName: 'rounded-none', bodyClassName: 'pb-0', footerClassName: 'py-4', overlayClassName: 'backdrop-blur-sm' }), { panel: null });

      expect(byRole(page.root, 'dialog')?.className).toMatch(/rounded-none$/);
      expect(document.querySelector('[data-modal-body]')?.className).toMatch(/pb-0$/);
      expect(document.querySelector('[data-slot="modal-footer"]')?.className).toMatch(/py-4$/);
      expect(document.querySelector('[data-slot="dialog-overlay"]')?.className).toMatch(/backdrop-blur-sm$/);
    });
  });
});


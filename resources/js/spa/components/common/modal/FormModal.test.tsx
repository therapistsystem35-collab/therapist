// @vitest-environment jsdom
import type { FormEvent } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, press, submit } from '@/test/dom';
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
});

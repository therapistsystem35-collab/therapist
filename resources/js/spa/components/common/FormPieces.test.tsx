// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byLabel, byRole, hasText, press, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ChoiceGroup } from './ChoiceGroup';
import { Field } from './Field';
import { FileField } from './FileField';
import { FormSection } from './FormSection';
import { PasswordInput } from './PasswordInput';
import { StickySaveBar } from './StickySaveBar';
import { TimeField } from './TimeField';

describe('FormSection', () => {
  it('is a named section with a heading, a description and its fields', async () => {
    const page = await renderPage(<FormSection title="Contact" description="How we reach them"><p>fields</p></FormSection>, { panel: null });

    expect(byRole(page.root, 'heading', 'Contact')).not.toBeNull();
    expect(page.root.querySelector('section[aria-labelledby]')).not.toBeNull();
    expect(hasText(page.root, 'How we reach them')).toBe(true);
    expect(hasText(page.root, 'fields')).toBe(true);
  });
});

describe('StickySaveBar', () => {
  it('keeps Save off for a form with no edits, and says so when there are unsaved edits', async () => {
    const onSave = vi.fn();
    const clean = await renderPage(<StickySaveBar dirty={false} onSave={onSave} />, { panel: null });
    expect((byRole(clean.root, 'button', 'Save') as HTMLButtonElement).disabled).toBe(true);
    expect(hasText(clean.root, 'You have unsaved changes')).toBe(false);
    clean.unmount();

    const dirty = await renderPage(<StickySaveBar dirty onSave={onSave} />, { panel: null });
    expect(hasText(dirty.root, 'You have unsaved changes')).toBe(true);
    await press(byRole(dirty.root, 'button', 'Save'));
    expect(onSave).toHaveBeenCalledTimes(1);
  });

  it('submits the page form when it is given the form id, and does not call onSave', async () => {
    const onSubmit = vi.fn();
    const onSave = vi.fn();
    const page = await renderPage(
      <>
        <form id="post-form" onSubmit={(event) => { event.preventDefault(); onSubmit(); }}>
          <input aria-label="Title" />
        </form>
        <StickySaveBar formId="post-form" onSave={onSave} />
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'button', 'Save')?.getAttribute('type')).toBe('submit');
    await press(byRole(page.root, 'button', 'Save'));
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(onSave).not.toHaveBeenCalled();
  });

  it('holds Cancel and shows Save as busy while a save runs', async () => {
    const page = await renderPage(<StickySaveBar busy onSave={() => undefined} onCancel={() => undefined} />, { panel: null });

    expect((byRole(page.root, 'button', 'Cancel') as HTMLButtonElement).disabled).toBe(true);
    expect(page.root.querySelector('button[aria-busy="true"]')).not.toBeNull();
  });
});

describe('PasswordInput', () => {
  it('hides the password until asked, and the button says what it will do', async () => {
    const page = await renderPage(<Field id="pw" label="New password"><PasswordInput id="pw" value="secret" onChange={() => undefined} /></Field>, { panel: null });
    const input = () => byLabel(page.root, 'New password') as HTMLInputElement;

    expect(input().type).toBe('password');
    await press(byRole(page.root, 'button', 'Show password'));
    expect(input().type).toBe('text');
    expect(byRole(page.root, 'button', 'Hide password')?.getAttribute('aria-pressed')).toBe('true');
  });

  it('is named and marked invalid by Field like any other control', async () => {
    const page = await renderPage(<Field id="pw" label="New password" error="Too short"><PasswordInput id="pw" value="" onChange={() => undefined} /></Field>, { panel: null });

    expect(byLabel(page.root, 'New password')?.getAttribute('aria-invalid')).toBe('true');
    expect(hasText(page.root, 'Too short')).toBe(true);
  });
});

describe('FileField', () => {
  async function pick(input: HTMLElement, files: File[]) {
    Object.defineProperty(input, 'files', { value: files, configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  it('hands the picked files to the page as plain Files', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Field id="doc" label="Document"><FileField id="doc" accept=".pdf" onChange={onChange} /></Field>, { panel: null });
    const input = byLabel(page.root, 'Document') as HTMLInputElement;
    const file = new File(['x'], 'mri.pdf', { type: 'application/pdf' });

    expect(input.type).toBe('file');
    expect(input.accept).toBe('.pdf');
    await pick(input, [file]);

    expect(onChange).toHaveBeenCalledWith([file]);
  });

  it('shows upload progress under the field when given it, and none otherwise', async () => {
    const withProgress = await renderPage(<FileField id="a" uploading progress={40} onChange={() => undefined} />, { panel: null });
    expect(hasText(withProgress.root, '40%')).toBe(true);
    withProgress.unmount();

    const plain = await renderPage(<FileField id="b" onChange={() => undefined} />, { panel: null });
    expect(plain.root.querySelector('[role="progressbar"]')).toBeNull();
  });
});

describe('TimeField', () => {
  const value = { hour: '9', minute: '00', period: 'AM' as const };

  it('reports only what changed: the hour, the minute or the period', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Field id="t" label="Time"><TimeField id="t" value={value} onChange={onChange} /></Field>, { panel: null });

    await typeInto(byLabel(page.root, 'Hour'), '10');
    expect(onChange).toHaveBeenLastCalledWith({ hour: '10' });
    await typeInto(byLabel(page.root, 'Minute'), '30');
    expect(onChange).toHaveBeenLastCalledWith({ minute: '30' });
    await press(byRole(page.root, 'radio', 'PM'));
    expect(onChange).toHaveBeenLastCalledWith({ period: 'PM' });
  });

  it('shows the current period as selected, and puts the field id on the hour box for the label', async () => {
    const page = await renderPage(<Field id="t" label="Time"><TimeField id="t" value={{ ...value, period: 'PM' }} onChange={() => undefined} /></Field>, { panel: null });

    expect(byRole(page.root, 'radio', 'PM')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'radio', 'AM')?.getAttribute('aria-checked')).toBe('false');
    expect(page.root.querySelector('input#t')).not.toBeNull();
  });
});

describe('ChoiceGroup', () => {
  const options = [
    { value: 'self', label: 'Patient', hint: 'Their own account' },
    { value: 'guardian', label: 'Guardian', hint: 'A parent or carer' },
    { value: 'other', label: 'Other', disabled: true },
  ];

  it('shows each option with its hint, and the chosen one as selected', async () => {
    const page = await renderPage(<ChoiceGroup label="Accept as" value="self" onChange={() => undefined} options={options} />, { panel: null });

    expect(hasText(page.root, 'A parent or carer')).toBe(true);
    expect(byRole(page.root, 'radio', /Patient/)?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'radio', /Guardian/)?.getAttribute('aria-checked')).toBe('false');
  });

  it('reports a pick, and ignores a disabled option', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<ChoiceGroup label="Accept as" value="self" onChange={onChange} options={options} />, { panel: null });

    await press(byRole(page.root, 'radio', /Guardian/));
    expect(onChange).toHaveBeenCalledWith('guardian');
    onChange.mockClear();
    await press(byRole(page.root, 'radio', /Other/));
    expect(onChange).not.toHaveBeenCalled();
    expect(allByRole(page.root, 'radio')).toHaveLength(3);
  });
});

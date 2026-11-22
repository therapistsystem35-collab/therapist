// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FileField } from './FileField';

async function pick(input: HTMLInputElement, files: File[]): Promise<void> {
  Object.defineProperty(input, 'files', { value: files, configurable: true });
  await act(async () => {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

function fileInput(root: HTMLElement): HTMLInputElement {
  return root.querySelector<HTMLInputElement>('input[type="file"]')!;
}

describe('FileField', () => {
  it('hands the picked files over as plain Files', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<FileField id="xray" accept="image/*" multiple onChange={onChange} />);
    const scan = new File(['x'], 'knee.png', { type: 'image/png' });
    const report = new File(['y'], 'report.png', { type: 'image/png' });

    await pick(fileInput(page.root), [scan, report]);

    expect(onChange).toHaveBeenCalledWith([scan, report]);
    expect(fileInput(page.root).getAttribute('accept')).toBe('image/*');
  });

  it('shows no progress for a plain picker, and the progress while uploading', async () => {
    const plain = await renderPage(<FileField onChange={() => undefined} />);
    expect(byRole(plain.root, 'progressbar')).toBeNull();
    plain.unmount();

    const uploading = await renderPage(<FileField onChange={() => undefined} uploading progress={42} />);
    expect(byRole(uploading.root, 'progressbar', 'Upload progress')).not.toBeNull();
    expect(hasText(uploading.root, '42%')).toBe(true);
  });

  it('draws a styled control for trigger="control", with the picked file name beside the button', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<FileField id="cover" trigger="control" emptyLabel="No file chosen" onChange={onChange} />);
    expect(hasText(page.root, 'No file chosen')).toBe(true);

    await pick(fileInput(page.root), [new File(['x'], 'cover.png', { type: 'image/png' })]);

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(hasText(page.root, 'cover.png')).toBe(true);
  });
});

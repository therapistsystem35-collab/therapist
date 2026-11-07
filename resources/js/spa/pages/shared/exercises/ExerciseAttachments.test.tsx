// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { ExerciseAttachment } from '../../../lib/api/shared/exercises';
import { ExerciseAttachments } from './ExerciseAttachments';

const DOCS = '/physio/exercises/e1/documents';

const attachment = (id: string, name: string): ExerciseAttachment => ({ id, url: `/files/${id}`, file_name: name, file_type: 'pdf', file_size: '120 KB', category: 'pdf', is_image: false, is_pdf: true });

const open = (documents: ExerciseAttachment[], canEdit = true, routes: Record<string, Handler> = {}) =>
  renderPage(<ExerciseAttachments panel="physio" exerciseId="e1" documents={documents} canEdit={canEdit} />, { routes });

async function pickFile(root: HTMLElement, file: File) {
  const input = root.querySelector<HTMLInputElement>('input[type="file"]')!;
  Object.defineProperty(input, 'files', { value: [file], configurable: true });
  await act(async () => {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

describe('ExerciseAttachments', () => {
  it('lists the files with their type and size, and links each one', async () => {
    const page = await open([attachment('d1', 'guide.pdf')]);

    expect(hasText(page.root, 'PDF · 120 KB')).toBe(true);
    expect(byRole(page.root, 'link', /guide\.pdf/)?.getAttribute('href')).toBe('/files/d1');
  });

  it('uploads a file', async () => {
    const page = await open([], true, { [`POST ${DOCS}`]: { data: { uploaded: true } } });
    expect(hasText(page.root, 'No attachments yet.')).toBe(true);

    await press(byRole(page.root, 'button', 'Upload attachment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    const file = new File(['%PDF'], 'guide.pdf', { type: 'application/pdf' });
    await pickFile(dialog, file);
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => page.api.calls(`POST ${DOCS}`).length === 1);
    expect(bodyOf<FormData>(page.api.last(`POST ${DOCS}`)).get('file')).toBe(file);
  });

  it('keeps the upload open with the refusal under the file', async () => {
    const page = await open([], true, { [`POST ${DOCS}`]: invalid({ file: ['Your storage is full.'] }) });

    await press(byRole(page.root, 'button', 'Upload attachment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await pickFile(dialog, new File(['x'], 'big.pdf', { type: 'application/pdf' }));
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => hasText(dialog, 'Your storage is full.'));
  });

  it('deletes a file after confirming', async () => {
    const page = await open([attachment('d1', 'guide.pdf')], true, { [`DELETE ${DOCS}/d1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', /guide\.pdf/));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Delete guide.pdf permanently?')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${DOCS}/d1`).length === 1);
  });

  it('offers no upload at the limit of five, and nothing to change without edit rights', async () => {
    const five = Array.from({ length: 5 }, (_, index) => attachment(`d${index}`, `file-${index}.pdf`));
    const full = await open(five);
    expect(byRole(full.root, 'button', 'Upload attachment')).toBeNull();
    full.unmount();

    const readOnly = await open([attachment('d1', 'guide.pdf')], false);
    expect(byRole(readOnly.root, 'button', 'Upload attachment')).toBeNull();
    expect(byRole(readOnly.root, 'button', /guide\.pdf/)).toBeNull();
  });
});

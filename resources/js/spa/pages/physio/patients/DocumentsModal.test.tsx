// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { invalid } from '@/test/api';
import { allByRole, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DocumentsModal } from './DocumentsModal';

/*
 * The patient's "All files" modal (profile ⋮ → Global documents). Production: the Filament
 * PatientGlobalDocumentsModal. These pin the requests (list, upload, file link, delete) and the
 * client-side search and type filter, which send nothing.
 */

const PID = 'enc/pat 1';
const BASE = `/physio/patients/${encodeURIComponent(PID)}/documents`;
const LIST = 'GET /physio/patients/:id/documents';
const UPLOAD = 'POST /physio/patients/:id/documents';
const LINK = 'GET /physio/patients/:id/documents/:kind/:file/url';
const DELETE = 'DELETE /physio/patients/:id/documents/:kind/:file';

const file = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id, kind: 'general', name, category: null, size: '1 MB', date: 'May 1, 2026', can_delete: true, ...extra,
});

const GROUPS = [
  { key: 'general', title: 'General', open: true, files: [file('f1', 'mri.pdf'), file('f2', 'knee.png', { category: 'X-ray' })] },
  { key: 'case-enc-1', title: 'Knee sprain', open: true, files: [file('f3', 'plan.pdf', { kind: 'case' })] },
  { key: 'case-enc-2', title: 'Old shoulder', open: false, files: [] },
];

async function render(routes: Record<string, unknown> = {}, locale: 'en' | 'ar' = 'en') {
  const page = await renderPage(
    <DocumentsModal patientId={PID} patientName="Ali Haddad" open onClose={() => undefined} />,
    { path: '/', locale, routes: { [LIST]: { data: GROUPS }, ...routes } as never },
  );
  const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the files dialog');
  await waitFor(() => hasText(dialog, 'mri.pdf'), 'the files');
  return { page, dialog };
}

async function pick(dialog: HTMLElement, picked: File) {
  const input = dialog.querySelector<HTMLInputElement>('input[type="file"]');
  if (input === null) throw new Error('No file input.');
  Object.defineProperty(input, 'files', { value: [picked], configurable: true });
  await act(async () => {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('DocumentsModal: requests', () => {
  it('lists the files of the patient', async () => {
    const { page } = await render();

    expect(page.api.calls(LIST)).toHaveLength(1);
    expect(page.api.last(LIST)?.url).toBe(BASE);
  });

  it('uploads one picked file to the chosen group as multipart group + files[0]', async () => {
    const { page, dialog } = await render({ [UPLOAD]: { data: { saved: 1 } } });

    await choose(dialog.querySelector('select'), 'case-enc-1');
    const picked = new File(['%PDF'], 'scan.pdf', { type: 'application/pdf' });
    await pick(dialog, picked);

    await waitFor(() => page.api.calls(UPLOAD).length === 1, 'the upload');
    const request = page.api.last(UPLOAD);
    expect(request?.url).toBe(BASE);
    const body = request?.data as FormData;
    expect(body).toBeInstanceOf(FormData);
    expect([...body.keys()]).toEqual(['group', 'files[0]']);
    expect(body.get('group')).toBe('case-enc-1');
    expect(body.get('files[0]')).toBe(picked);
  });

  it('opens a selected file through its short-lived link in a new tab', async () => {
    const opened = vi.spyOn(window, 'open').mockImplementation(() => null);
    const { page, dialog } = await render({ [LINK]: { data: { url: 'https://files.test/plan' } } });

    await press(byRole(dialog, 'button', /^plan\.pdf/));
    const downloads = allByRole(dialog, 'button', 'Download');
    await press(downloads[downloads.length - 1]);

    await waitFor(() => opened.mock.calls.length === 1, 'the new tab');
    expect(page.api.last(LINK)?.url).toBe(`${BASE}/case/f3/url`);
    expect(opened).toHaveBeenCalledWith('https://files.test/plan', '_blank', 'noopener');
  });

  it('deletes a file only after the confirmation', async () => {
    const { page, dialog } = await render({ [DELETE]: {} });

    await press(byRole(dialog, 'button', /^mri\.pdf/));
    const deletes = allByRole(dialog, 'button', 'Delete');
    await press(deletes[deletes.length - 1]);
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null, 'the confirmation');
    expect(page.api.calls(DELETE)).toHaveLength(0);
    await press(byRole(ask, 'button', 'Delete'));

    await waitFor(() => page.api.calls(DELETE).length === 1, 'the delete');
    expect(page.api.last(DELETE)?.url).toBe(`${BASE}/general/f1`);
  });

  it('searches on the client: typing sends no request', async () => {
    const { page, dialog } = await render();
    const before = page.api.requests.length;

    await typeInto(dialog.querySelector('input[type="search"]'), 'knee');

    await waitFor(() => !hasText(dialog, 'mri.pdf'), 'the search to narrow the tree');
    expect(hasText(dialog, 'knee.png')).toBe(true);
    expect(page.api.requests.length).toBe(before);
  });

  it('keeps the dialog open and the upload unsent when the server refuses the file', async () => {
    const { page, dialog } = await render({ [UPLOAD]: invalid({ 'files.0': ['File size may not exceed 20 MB.'] }) });

    await pick(dialog, new File(['x'], 'huge.pdf', { type: 'application/pdf' }));

    await waitFor(() => page.api.calls(UPLOAD).length === 1, 'the upload');
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });
});

describe('DocumentsModal: production layout and copy', () => {
  it('titles the modal "name · All files" and counts files and groups', async () => {
    const { dialog } = await render();

    expect(byRole(dialog, 'heading', 'Ali Haddad · All files')).not.toBeNull();
    expect(hasText(dialog, '3 files · 3 groups')).toBe(true);
  });

  it('pluralises the counts in English', async () => {
    const one = [{ key: 'general', title: 'General', open: true, files: [file('f1', 'mri.pdf')] }];
    const { dialog } = await render({ [LIST]: { data: one } });
    expect(hasText(dialog, '1 file · 1 group')).toBe(true);
    expect(hasText(dialog, '1 of 1 file')).toBe(true);
  });

  it('pluralises the counts in Arabic', async () => {
    const { dialog } = await render({}, 'ar');
    expect(hasText(dialog, '٣ ملفات · ٣ مجموعات')).toBe(true);
    expect(hasText(dialog, '٣ من ٣ ملفات')).toBe(true);
    expect(byRole(dialog, 'radiogroup', 'نوع المستند')?.getAttribute('dir')).toBe('rtl');
  });

  it('filters by type with a single-choice pill group that reports the checked pill', async () => {
    const { page, dialog } = await render();
    const before = page.api.requests.length;
    const pills = byRole(dialog, 'radiogroup', 'Document type');
    expect(pills).not.toBeNull();
    expect(allByRole(pills!, 'radio').map((pill) => pill.textContent)).toEqual(['All', 'PDF', 'Images', 'Video', 'Docs']);
    expect(byRole(pills!, 'radio', 'All')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(pills!, 'radio', 'Images'));

    expect(byRole(pills!, 'radio', 'Images')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(pills!, 'radio', 'All')?.getAttribute('aria-checked')).toBe('false');
    expect(hasText(dialog, 'knee.png')).toBe(true);
    expect(hasText(dialog, 'mri.pdf')).toBe(false);
    // Groups without a match hide while filtering, as in production.
    expect(byRole(dialog, 'button', /^Knee sprain\d/)).toBeNull();
    expect(hasText(dialog, '1 of 3 files')).toBe(true);
    expect(page.api.requests.length).toBe(before);
  });

  it('says so when nothing matches the search', async () => {
    const { dialog } = await render();

    await typeInto(byRole(dialog, 'textbox', 'Search files'), 'zzz');

    await waitFor(() => hasText(dialog, 'No files match. Try another word or switch the type filter.'), 'the no-match line');
    expect(hasText(dialog, '0 of 3 files')).toBe(true);
  });

  it('searches the group title too', async () => {
    const { dialog } = await render();

    await typeInto(byRole(dialog, 'textbox', 'Search files'), 'sprain');

    await waitFor(() => !hasText(dialog, 'mri.pdf'), 'the search to narrow the tree');
    expect(hasText(dialog, 'plan.pdf')).toBe(true);
  });

  it('shows the tree root, group counts, a closed pill, "No files yet", and collapses and expands every group', async () => {
    const { dialog } = await render();

    expect(hasText(dialog, 'Patient files')).toBe(true);
    expect(byRole(dialog, 'button', 'General2')?.getAttribute('aria-expanded')).toBe('true');
    expect(byRole(dialog, 'button', 'Old shoulderClosed0')).not.toBeNull();
    expect(hasText(dialog, 'No files yet')).toBe(true);

    await press(byRole(dialog, 'button', 'Collapse all'));
    expect(byRole(dialog, 'button', 'General2')?.getAttribute('aria-expanded')).toBe('false');
    expect(hasText(dialog, 'mri.pdf')).toBe(false);

    await press(byRole(dialog, 'button', 'Expand all'));
    expect(byRole(dialog, 'button', 'General2')?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(dialog, 'mri.pdf')).toBe(true);
  });

  it('shows the plain empty preview copy', async () => {
    const { dialog } = await render();

    expect(hasText(dialog, 'Select a file')).toBe(true);
    expect(hasText(dialog, 'Its details and where it was saved will show here.')).toBe(true);
  });

  it('offers only open groups to upload to, with their file counts', async () => {
    const { dialog } = await render();
    const select = byRole(dialog, 'combobox', 'Group') as HTMLSelectElement;

    expect(select.labels?.[0]?.textContent).toBe('Upload to');
    expect(Array.from(select.options).map((option) => option.textContent)).toEqual(['General (2)', 'Knee sprain (1)']);
    expect(byRole(dialog, 'button', 'Choose files and upload')).not.toBeNull();
    expect(dialog.querySelector('output')?.textContent).toBe('Pick a group, then add files.');
    expect(hasText(dialog, '20 MB')).toBe(false);
  });

  it('reports the saved file in the status line', async () => {
    const { page, dialog } = await render({ [UPLOAD]: { data: { saved: 1 } } });

    await pick(dialog, new File(['%PDF'], 'scan.pdf', { type: 'application/pdf' }));

    await waitFor(() => dialog.querySelector('output')?.textContent === '1 file added to General', 'the saved status');
    expect(page.api.calls(UPLOAD)).toHaveLength(1);
  });

  it('shows the size limit only when the server refuses the file', async () => {
    const { dialog } = await render({ [UPLOAD]: invalid({ 'files.0': ['File size may not exceed 20 MB.'] }) });

    await pick(dialog, new File(['x'], 'huge.pdf', { type: 'application/pdf' }));

    await waitFor(() => hasText(dialog, 'File size may not exceed 20 MB.'), 'the refusal');
    expect(dialog.querySelector('output')?.textContent).toBe('Upload failed. Try again.');
  });
});

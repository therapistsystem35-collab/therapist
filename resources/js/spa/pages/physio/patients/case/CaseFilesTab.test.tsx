// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, press, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { useCaseDocuments } from '../../../../lib/api/physio/cases';
import { CaseFilesTab } from './CaseFilesTab';

/*
 * The case Files tab on its own: the page's `useCaseDocuments` query passed in, the list, download (a short-lived
 * link opened in a new tab), delete behind a danger confirm, the empty and error states, and a closed case.
 */

const DOCS = 'GET /physio/patients/:id/cases/:case/documents';
const URL_ROUTE = 'GET /physio/patients/:id/cases/:case/documents/:doc/url';
const DELETE = 'DELETE /physio/patients/:id/cases/:case/documents/:doc';

const DOC_A = {
  id: 'd1',
  file_name: 'knee-xray.pdf',
  file_name_preview: 'knee-xray.pdf',
  file_name_truncated: false,
  category: 'X-ray',
  category_preview: 'X-ray',
  category_truncated: false,
  file_type: 'PDF',
  size: '1.2 MB',
  date: 'May 01, 2026',
};
const DOC_B = { ...DOC_A, id: 'd2', file_name: 'referral.png', category: null, category_preview: null, file_type: 'PNG', size: '300 KB' };

const list = (documents: unknown[], closed = false) => ({ data: { patient_id: 'p1', case_id: 'c1', patient_name: 'Ali', title: 'Knee', closed, documents } });

function Harness({ closed, onUpload }: { closed: boolean; onUpload: () => void }) {
  const documents = useCaseDocuments('p1', 'c1');
  return <CaseFilesTab patientId="p1" caseId="c1" closed={closed} documents={documents} onUpload={onUpload} />;
}

async function open(routes: Record<string, unknown>, closed = false, onUpload = vi.fn()) {
  const page = await renderPage(<Harness closed={closed} onUpload={onUpload} />, { path: '/physio-dashboard/patients/case', routes: routes as never });
  return page;
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('CaseFilesTab', () => {
  it('lists the documents with their category, type, size and date', async () => {
    const page = await open({ [DOCS]: list([DOC_A, DOC_B]) });
    const table = await waitFor(() => byRole(page.root, 'table', 'Files'), 'the files table');

    expect(allByRole(table, 'row')).toHaveLength(3);
    expect(hasText(table, 'knee-xray.pdf')).toBe(true);
    expect(hasText(table, 'referral.png')).toBe(true);
    expect(hasText(table, 'X-ray')).toBe(true);
    expect(hasText(table, '1.2 MB')).toBe(true);
    expect(hasText(table, 'May 01, 2026')).toBe(true);
    expect(byRole(page.root, 'button', 'Upload document')).not.toBeNull();
  });

  it('opens a download link in a new tab', async () => {
    const opened = vi.spyOn(window, 'open').mockReturnValue(null);
    const page = await open({ [DOCS]: list([DOC_A]), [URL_ROUTE]: { data: { url: 'https://files.test/knee.pdf' } } });

    await press(await waitFor(() => byRole(page.root, 'button', 'Download knee-xray.pdf'), 'the download button'));

    await waitFor(() => opened.mock.calls.length > 0 || null, 'window.open');
    expect(page.api.last(URL_ROUTE)?.url).toContain('/documents/d1/url');
    expect(opened).toHaveBeenCalledWith('https://files.test/knee.pdf', '_blank', 'noopener');
  });

  it('deletes a document after the danger confirm', async () => {
    // The delete answers with the new list; the refetch that follows every case write sees it too.
    let documents = [DOC_A, DOC_B];
    const page = await open({
      [DOCS]: () => list(documents),
      [DELETE]: () => {
        documents = [DOC_B];
        return list(documents);
      },
    });

    await press(await waitFor(() => byRole(page.root, 'button', 'Delete knee-xray.pdf'), 'the delete button'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete document?') ?? byRole(page.root, 'dialog', 'Delete document?'), 'the confirm');
    expect(hasText(dialog, 'knee-xray.pdf')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete'));

    await waitFor(() => (hasText(page.root, 'knee-xray.pdf') ? null : true), 'the row to go');
    expect(page.api.last(DELETE)?.url).toContain('/documents/d1');
    expect(hasText(page.root, 'referral.png')).toBe(true);
  });

  it('shows the empty state with the upload button', async () => {
    const onUpload = vi.fn();
    const page = await open({ [DOCS]: list([]) }, false, onUpload);

    await waitFor(() => (hasText(page.root, 'No files yet.') ? true : null), 'the empty state');
    const buttons = allByRole(page.root, 'button', 'Upload document');
    expect(buttons).toHaveLength(1);
    await press(buttons[0]);
    expect(onUpload).toHaveBeenCalledTimes(1);
  });

  it('offers no upload or delete on a closed case', async () => {
    const page = await open({ [DOCS]: list([DOC_A], true) }, true);

    await waitFor(() => byRole(page.root, 'button', 'Download knee-xray.pdf'), 'the list');
    expect(byRole(page.root, 'button', 'Delete knee-xray.pdf')).toBeNull();
    expect(byRole(page.root, 'button', 'Upload document')).toBeNull();
  });

  it('retries after a failed load', async () => {
    let calls = 0;
    const page = await open({
      [DOCS]: () => {
        calls += 1;
        return calls === 1 ? reply(500) : list([DOC_A]);
      },
    });

    // The query client retries once by default in some setups; wait for the error state, whatever the count.
    await press(await waitFor(() => byRole(page.root, 'button', /Try again|Retry/), 'the retry button', 20_000));
    await waitFor(() => byRole(page.root, 'table', 'Files'), 'the list after retrying');
    await waitForGone(() => byRole(page.root, 'button', /Try again|Retry/), 'the error state');
  });
});

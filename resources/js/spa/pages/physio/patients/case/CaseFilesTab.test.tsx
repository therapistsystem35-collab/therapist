// @vitest-environment jsdom
import { act, useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, key, press, submit, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { CaseDocument, CaseDocuments } from '../../../../lib/api/physio/cases';
import { CaseFilesTab } from './CaseFilesTab';

const DOCS = '/physio/patients/p1/cases/c1/documents';

const document_ = (id: string, name: string): CaseDocument => ({
  id,
  file_name: name,
  file_name_preview: name,
  file_name_truncated: false,
  category: 'X-ray',
  category_preview: 'X-ray',
  category_truncated: false,
  file_type: 'PDF',
  size: '1.2 MB',
  date: 'Nov 2, 2026',
});

const list = (documents: CaseDocument[], extra: Partial<CaseDocuments> = {}) => ({
  data: {
    patient_id: 'p1',
    patient_name: 'Rana Haddad',
    case_id: 'c1',
    title: 'Knee pain',
    closed: false,
    documents,
    ...extra,
  },
});

function Host({ uploadOpen: initial = false }: { uploadOpen?: boolean }) {
  const [uploadOpen, setUploadOpen] = useState(initial);
  return <CaseFilesTab patientId="p1" caseId="c1" uploadOpen={uploadOpen} onUploadOpenChange={setUploadOpen} />;
}

const open = (
  routes: Record<string, Handler> = { [`GET ${DOCS}`]: list([document_('d1', 'knee-xray.pdf')]) },
  props: { uploadOpen?: boolean } = {},
) =>
  renderPage(
    <Host uploadOpen={props.uploadOpen} />,
    { path: '/physio-dashboard/patients/case', routes },
  );

async function loaded(routes?: Record<string, Handler>, props?: { uploadOpen?: boolean }) {
  const page = await open(routes, props);
  await waitFor(() => hasText(page.root, 'knee-xray.pdf') || hasText(page.root, 'No documents yet') || hasText(page.root, 'Case not found') || byRole(page.root, 'alert'), 'the documents');
  return page;
}

afterEach(() => vi.unstubAllGlobals());

describe('CaseFilesTab', () => {
  it('lists the case files', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'knee-xray.pdf')).toBe(true);
  });

  it('uploads a file with its category', async () => {
    let stored: CaseDocument[] = [];
    const page = await loaded({
      [`GET ${DOCS}`]: () => list(stored),
      [`POST ${DOCS}`]: () => {
        stored = [document_('d2', 'referral.pdf')];
        return list(stored);
      },
    });
    expect(hasText(page.root, 'No documents yet')).toBe(true);

    await press(byRole(page.root, 'button', 'Upload doc'));
    const input = page.root.querySelector<HTMLInputElement>('#case-upload-file')!;
    const file = new File(['%PDF'], 'referral.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await choose(byLabel(page.root, /^Category/), 'Referral letter');
    await press(byRole(page.root, 'button', 'Upload'));

    await waitFor(() => hasText(page.root, 'referral.pdf'), 'the new file in the list');
    const body = page.api.last(`POST ${DOCS}`)?.data as FormData;
    expect(body.get('caseUploadFile')).toBe(file);
    expect(body.get('caseUploadCategory')).toBe('Referral letter');
    expect(byRole(page.root, 'button', 'Upload doc')).not.toBeNull();
  });

  it('keeps the upload open with the 422 under the file', async () => {
    const page = await loaded({ [`GET ${DOCS}`]: list([]), [`POST ${DOCS}`]: invalid({ caseUploadFile: ['The file may not be greater than 20 MB.'] }) });

    await press(byRole(page.root, 'button', 'Upload doc'));
    await press(byRole(page.root, 'button', 'Upload'));

    await waitFor(() => hasText(page.root, 'The file may not be greater than 20 MB.'));
    expect(hasText(page.root, 'Upload document')).toBe(true);
  });

  it('opens the upload when uploadOpen is set', async () => {
    const page = await loaded({ [`GET ${DOCS}`]: list([]) }, { uploadOpen: true });

    expect(hasText(page.root, 'Upload document')).toBe(true);
  });

  it('downloads through a short-lived link, and deletes after confirming', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    let stored = [document_('d1', 'knee-xray.pdf')];
    const page = await loaded({
      [`GET ${DOCS}`]: () => list(stored),
      [`GET ${DOCS}/d1/url`]: { data: { url: 'https://files.test/d1?sig=1' } },
      [`DELETE ${DOCS}/d1`]: () => {
        stored = [];
        return list(stored);
      },
    });

    await press(byRole(page.root, 'button', 'Download: knee-xray.pdf'));
    await waitFor(() => assign.mock.calls.length === 1);
    expect(assign).toHaveBeenCalledWith('https://files.test/d1?sig=1');

    await key(byRole(page.root, 'button', 'More actions for knee-xray.pdf'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Delete knee-xray.pdf permanently?')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete'));
    await waitFor(() => hasText(page.root, 'No documents yet'));
  });

  it('is read only on a closed case', async () => {
    const page = await loaded(
      { [`GET ${DOCS}`]: list([document_('d1', 'knee-xray.pdf')], { closed: true }) },
      { uploadOpen: true },
    );

    expect(hasText(page.root, 'Case closed')).toBe(true);
    expect(byRole(page.root, 'button', 'Upload doc')).toBeNull();
    expect(hasText(page.root, 'Upload document')).toBe(false);
    expect(byRole(page.root, 'button', 'More actions for knee-xray.pdf')).toBeNull();
    expect(byRole(page.root, 'button', 'Download: knee-xray.pdf')).not.toBeNull();
  });

  it('says the case is not found for a 404, instead of offering a retry', async () => {
    const page = await open({ [`GET ${DOCS}`]: reply(404, {}) });

    await waitFor(() => hasText(page.root, 'Case not found'));
    expect(byRole(page.root, 'button', 'Try again')).toBeNull();
  });

  it('uploads from Enter in the form, like the button', async () => {
    const page = await loaded({ [`GET ${DOCS}`]: list([]), [`POST ${DOCS}`]: invalid({ caseUploadFile: ['The file field is required.'] }) });

    await press(byRole(page.root, 'button', 'Upload doc'));
    await submit(page.root.querySelector('#case-upload-file')?.closest('form') ?? null);

    await waitFor(() => page.api.calls(`POST ${DOCS}`).length === 1);
  });

  it('shows a retryable error when the list fails', async () => {
    const page = await open({ [`GET ${DOCS}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${DOCS}`, list([]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'No documents yet'));
  });
});

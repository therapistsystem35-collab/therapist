// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseDocumentsPage } from './CaseDocumentsPage';

describe('CaseDocumentsPage', () => {
  it('sends the old documents URL to the case Files tab', async () => {
    const page = await renderPage(<CaseDocumentsPage />, {
      path: '/physio-dashboard/patients/case-documents?patient_id=p1&case_id=c1',
    });

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/case');
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&section=files');
  });

  it('keeps action=upload when redirecting', async () => {
    const page = await renderPage(<CaseDocumentsPage />, {
      path: '/physio-dashboard/patients/case-documents?patient_id=p1&case_id=c1&action=upload',
    });

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/case');
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&section=files&action=upload');
  });

  it('sends incomplete links back to the patients list', async () => {
    const page = await renderPage(<CaseDocumentsPage />, {
      path: '/physio-dashboard/patients/case-documents?patient_id=p1',
    });

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients');
  });
});

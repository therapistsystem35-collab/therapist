// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatientSessionPage } from './PatientSessionPage';

const open = (search: string) => renderPage(<PatientSessionPage />, { path: `/physio-dashboard/patients/session${search}`, route: '/physio-dashboard/patients/*' });

describe('PatientSessionPage', () => {
  it('sends the old session bookmark to the case with the session picked', async () => {
    const page = await open('?patient_id=p1&case_id=c1&session_id=s1');

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/case');
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&session_id=s1');
  });

  it('keeps only the ids the bookmark had', async () => {
    const page = await open('?patient_id=p1');

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/case');
    expect(page.location().search).toBe('?patient_id=p1');
  });
});

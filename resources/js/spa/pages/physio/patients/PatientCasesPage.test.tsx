// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatientCasesPage } from './PatientCasesPage';

describe('PatientCasesPage', () => {
  it('sends the old cases bookmark to the cases section of the profile', async () => {
    const page = await renderPage(<PatientCasesPage />, { path: '/physio-dashboard/patients/cases?patient_id=enc%2F1%2Bx', route: '/physio-dashboard/patients/*' });

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.location().search).toBe('?patient_id=enc%2F1%2Bx');
    expect(page.location().hash).toBe('#section-cases');
  });

  it('asks for a patient when the link has none', async () => {
    const page = await renderPage(<PatientCasesPage />, { path: '/physio-dashboard/patients/cases' });

    expect(hasText(page.root, 'Choose a patient.')).toBe(true);
    expect(page.location().pathname).toBe('/physio-dashboard/patients/cases');
  });
});

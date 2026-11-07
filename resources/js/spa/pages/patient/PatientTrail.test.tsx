// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseDetailPage } from './CaseDetailPage';
import { TherapistDetailPage } from './TherapistDetailPage';

/** The shell header owns the breadcrumb trail; these pages keep only a back link in the body. */
describe('patient therapist page', () => {
  const route = '/patient-dashboard/therapist/:encryptedPatientId';
  const path = '/patient-dashboard/therapist/abc';
  const therapist = { pageTitle: 'Dr. Maya Saab', therapist: { name: 'Dr. Maya Saab', type: 'Sports', phone: null, phoneDisplay: null, email: null }, fileNo: null, isActive: true, cases: [] };

  it('registers the trail for the shell header and shows one back link, no second trail', async () => {
    const page = await renderPage(<TherapistDetailPage />, { path, route, panel: 'patient', routes: { 'GET /patient/relationships/:id': { data: therapist } } });
    await waitFor(() => byRole(page.root, 'heading', 'Dr. Maya Saab'));

    expect(page.meta().breadcrumbs).toEqual([
      { url: '/patient-dashboard', label: 'Home' },
      { url: null, label: 'Dr. Maya Saab' },
    ]);
    expect(byRole(page.root, 'link', 'Back to your treatment')?.getAttribute('href')).toBe('/patient-dashboard');
    expect(page.root.querySelector('nav[aria-label*="readcrumb" i]')).toBeNull();
    expect(page.root.querySelectorAll('a[href="/patient-dashboard"]')).toHaveLength(1);
  });

  it('keeps the way back while loading and when the load fails', async () => {
    let release: (value: unknown) => void = () => undefined;
    const loading = await renderPage(<TherapistDetailPage />, { path, route, panel: 'patient', routes: { 'GET /patient/relationships/:id': () => new Promise((resolve) => { release = resolve; }) } });
    expect(byRole(loading.root, 'link', 'Back to your treatment')).not.toBeNull();
    release(reply(500, {}));
    loading.unmount();

    const failed = await renderPage(<TherapistDetailPage />, { path, route, panel: 'patient', routes: { 'GET /patient/relationships/:id': reply(500, {}) } });
    await waitFor(() => byRole(failed.root, 'alert'));
    expect(byRole(failed.root, 'link', 'Back to your treatment')).not.toBeNull();
  });
});

describe('patient case page', () => {
  it('keeps the way back to the treatment list when the case fails to load', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: '/patient-dashboard/case/xyz', route: '/patient-dashboard/case/:encryptedInjuryId', panel: 'patient', routes: { 'GET /patient/cases/:id': reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(byRole(page.root, 'link', 'Back to treatment cases')?.getAttribute('href')).toBe('/patient-dashboard');
    expect(hasText(page.root, 'Home')).toBe(false);
  });
});

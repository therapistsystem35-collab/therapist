// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { TherapistCase, TherapistDetail } from '../../lib/api/patient/home';
import { TherapistDetailPage } from './TherapistDetailPage';

const treatment = (id: string, title: string, extra: Partial<TherapistCase> = {}): TherapistCase => ({
  encryptedId: id,
  title,
  status: 'active',
  injuryDate: 'Oct 1, 2026',
  endDate: null,
  sessionCount: 3,
  latestSessionDate: 'Nov 2, 2026',
  ...extra,
});

function detail(extra: Partial<TherapistDetail> = {}): { data: TherapistDetail } {
  return {
    data: {
      pageTitle: 'Dr. Maya Saab',
      therapist: { name: 'Dr. Maya Saab', type: 'Sports physio', phone: '+96170123456', phoneDisplay: '+961 70 123 456', email: 'maya@example.test' },
      fileNo: 'F-102',
      isActive: true,
      cases: [treatment('c/1', 'Knee pain'), treatment('c2', 'Back pain', { status: 'on_hold', sessionCount: 1 }), treatment('c3', 'Ankle sprain', { status: 'closed', endDate: 'Mar 3, 2026', sessionCount: 0, latestSessionDate: null })],
      ...extra,
    },
  };
}

const open = (answer: unknown = detail()) =>
  renderPage(<TherapistDetailPage />, {
    path: '/patient-dashboard/therapist/enc1',
    route: '/patient-dashboard/therapist/:encryptedPatientId',
    panel: 'patient',
    routes: { 'GET /patient/relationships/enc1': answer },
  });

describe('patient TherapistDetailPage', () => {
  it('shows the therapist, its badges and how to reach them', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'heading', 'Dr. Maya Saab'));

    expect(hasText(page.root, 'Sports physio')).toBe(true);
    expect(hasText(page.root, 'Access approved')).toBe(true);
    expect(hasText(page.root, 'File number')).toBe(false);
    expect(byRole(page.root, 'link', /Call .*\+961 70 123 456/)?.getAttribute('href')).toBe('tel:+96170123456');
    expect(byRole(page.root, 'link', /Email .*maya@example\.test/)?.getAttribute('href')).toBe('mailto:maya@example.test');
  });

  it('groups the cases into active and past treatment, with their dates and sessions', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Knee pain'));

    expect(hasText(page.root, 'Active treatment 1')).toBe(true);
    expect(hasText(page.root, 'Past treatment 2')).toBe(true);
    expect(hasText(page.root, 'Since Oct 01, 2026 · 3 sessions')).toBe(true);
    expect(hasText(page.root, 'Closed Mar 03, 2026 · No sessions')).toBe(true);
    expect(hasText(page.root, 'Latest session: Nov 2, 2026')).toBe(true);
    // Production reads any case that is not active as closed.
    expect(hasText(page.root, 'On hold')).toBe(false);
  });

  it('opens a case with its encoded id', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Knee pain'));

    await press(allByRole(page.root, 'link', 'View sessions & progress')[0]);
    expect(page.location().pathname).toBe('/patient-dashboard/case/c%2F1');
  });

  it('says when there are no cases, and leaves out missing contact details', async () => {
    const base = detail().data;
    const page = await open({ data: { ...base, cases: [], fileNo: null, therapist: { ...base.therapist, phone: null, email: null } } });
    await waitFor(() => hasText(page.root, 'No cases yet'));

    expect(hasText(page.root, 'Contact therapist')).toBe(true);
    expect(page.root.querySelector('a.contact-link')).toBeNull();
  });

  it('falls back for a missing therapist name and type, and an untitled case', async () => {
    const base = detail().data;
    const page = await open({
      data: { ...base, pageTitle: null, therapist: { ...base.therapist, name: null, type: null }, cases: [{ ...base.cases[0], title: null }] },
    });
    await waitFor(() => byRole(page.root, 'heading', 'Your therapist'));

    expect(hasText(page.root, 'Untitled case')).toBe(true);
    expect(page.meta().title).toBe('Therapist');
  });
});

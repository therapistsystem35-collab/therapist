// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { mockMedia } from '@/test/media';
import { allByRole, byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatientRecordNav } from './PatientRecordNav';

const tabs = (root: HTMLElement) => allByRole(byRole(root, 'navigation', 'Patient record sections')!, 'link').map((link) => [link.textContent, link.getAttribute('href'), link.getAttribute('aria-current')]);

describe('PatientRecordNav', () => {
  it('links the four record sections with the encoded patient id, and marks the current one', async () => {
    const page = await renderPage(<PatientRecordNav patientId="enc/1+x" current="history" />, { path: '/physio-dashboard/patients/medical-history' });

    expect(tabs(page.root)).toEqual([
      ['Overview', '/physio-dashboard/patients/profile?patient_id=enc%2F1%2Bx', null],
      ['History', '/physio-dashboard/patients/medical-history?patient_id=enc%2F1%2Bx', 'page'],
      ['Intake', '/physio-dashboard/patients/subjective-info?patient_id=enc%2F1%2Bx', null],
      ['Visits', '/physio-dashboard/patients/appointments?patient_id=enc%2F1%2Bx', null],
    ]);
  });

  it('shows the patient name above the nav on the sub-pages, never on the overview', async () => {
    const history = await renderPage(<PatientRecordNav patientId="p1" current="history" patientName="James Demo" />);
    expect(history.root.querySelector('[data-record-nav-name]')?.textContent).toBe('James Demo');
    history.unmount();

    const overview = await renderPage(<PatientRecordNav patientId="p1" current="overview" patientName="James Demo" />);
    expect(overview.root.querySelector('[data-record-nav-name]')).toBeNull();
  });

  it('adds the case and files tabs when a case is open, with the urls the page gives', async () => {
    const page = await renderPage(
      <PatientRecordNav patientId="p1" current="files" profileUrl="/physio-dashboard/patients/profile?patient_id=p1#cases" caseUrl="/physio-dashboard/patients/case?patient_id=p1&case_id=c1" documentsUrl="/physio-dashboard/patients/case-documents?patient_id=p1&case_id=c1" />,
      { path: '/physio-dashboard/patients/case-documents' },
    );

    expect(tabs(page.root).map(([label]) => label)).toEqual(['Overview', 'History', 'Intake', 'Visits', 'Case', 'Files']);
    expect(byRole(page.root, 'link', 'Overview')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p1#cases');
    expect(byRole(page.root, 'link', 'Files')?.getAttribute('aria-current')).toBe('page');
  });
});

describe('PatientRecordNav compactOnly', () => {
  let restore: () => void = () => undefined;
  afterEach(() => restore());

  it('shows the tabs below 1024px only, and always without the flag', async () => {
    restore = mockMedia(['(min-width: 1024px)']);
    const wide = await renderPage(<PatientRecordNav patientId="p1" current="overview" compactOnly />);
    expect(byRole(wide.root, 'navigation', 'Patient record sections')).toBeNull();
    wide.unmount();

    const always = await renderPage(<PatientRecordNav patientId="p1" current="overview" />);
    expect(byRole(always.root, 'navigation', 'Patient record sections')).not.toBeNull();
    always.unmount();
    restore();

    restore = mockMedia([]);
    const narrow = await renderPage(<PatientRecordNav patientId="p1" current="overview" compactOnly />);
    expect(byRole(narrow.root, 'navigation', 'Patient record sections')).not.toBeNull();
  });
});

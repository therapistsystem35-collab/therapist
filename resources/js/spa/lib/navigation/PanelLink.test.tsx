// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { isMigrated, PanelLink } from './PanelLink';

describe('isMigrated', () => {
  it('keeps panel pages inside React, query and hash ignored', () => {
    expect(isMigrated('/physio-dashboard/patients')).toBe(true);
    expect(isMigrated('/admin-dashboard?tab=leads#top')).toBe(true);
  });

  it('sends downloads, reports and non-panel paths to the server', () => {
    expect(isMigrated('/physio-dashboard/exports/abc')).toBe(false);
    expect(isMigrated('/physio-dashboard/cases/abc/view')).toBe(false);
    expect(isMigrated('/physio-dashboard/physio-exports/abc')).toBe(false);
    expect(isMigrated('/admin-dashboard/therapist-exports')).toBe(false);
    expect(isMigrated('/login')).toBe(false);
    expect(isMigrated('')).toBe(false);
  });
});

describe('PanelLink', () => {
  it('routes a panel path on the client', async () => {
    const page = await renderPage(<PanelLink to="/physio-dashboard/patients">Patients</PanelLink>, { path: '/physio-dashboard' });

    await press(byRole(page.root, 'link', 'Patients'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients');
  });

  it('renders a plain link for a server document', async () => {
    const page = await renderPage(<PanelLink to="/physio-dashboard/exports/abc">Download</PanelLink>, { path: '/physio-dashboard' });

    expect(byRole(page.root, 'link', 'Download')?.getAttribute('href')).toBe('/physio-dashboard/exports/abc');
  });
});

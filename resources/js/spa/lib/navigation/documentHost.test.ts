// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Panel } from '../spaConfig';
import { panelOf, reloadIfDocumentHostChanged } from './documentHost';

function servedBy(panel: Panel | null): ReturnType<typeof vi.fn> {
  window.__theralinkSpa = { panel, basename: '', echo: null, rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 } };
  const replace = vi.fn();
  vi.stubGlobal('location', { ...window.location, replace });
  return replace;
}

afterEach(() => {
  vi.unstubAllGlobals();
  delete window.__theralinkSpa;
});

describe('panelOf', () => {
  it('maps each dashboard root and its subpaths to its panel', () => {
    expect(panelOf('/admin-dashboard')).toBe('admin');
    expect(panelOf('/physio-dashboard/patients/abc')).toBe('physio');
    expect(panelOf('/patient-dashboard/')).toBe('patient');
  });

  it('gives null for auth, booking, public pages and look-alike paths', () => {
    expect(panelOf('/login')).toBeNull();
    expect(panelOf('/book/demo')).toBeNull();
    expect(panelOf('/physio-dashboardx')).toBeNull();
  });
});

describe('reloadIfDocumentHostChanged', () => {
  it('stays put for a route inside the panel that served the document', () => {
    const replace = servedBy('physio');
    reloadIfDocumentHostChanged('/physio-dashboard/patients', '?q=ali', '');
    expect(replace).not.toHaveBeenCalled();
  });

  it('loads another panel, or a page outside the panels, from scratch with its query and hash', () => {
    const replace = servedBy('physio');
    reloadIfDocumentHostChanged('/admin-dashboard/leads', '?page=2', '#top');
    reloadIfDocumentHostChanged('/login', '', '');
    expect(replace.mock.calls).toEqual([['/admin-dashboard/leads?page=2#top'], ['/login']]);
  });

  it('from an auth or public document, reloads only when entering a panel', () => {
    const replace = servedBy(null);
    reloadIfDocumentHostChanged('/forgot-password', '', '');
    expect(replace).not.toHaveBeenCalled();

    reloadIfDocumentHostChanged('/patient-dashboard', '', '');
    expect(replace).toHaveBeenCalledWith('/patient-dashboard');
  });
});

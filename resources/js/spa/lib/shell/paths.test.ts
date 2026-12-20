// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { isActivePath, pathMatches, shellPath } from './paths';

function serveAt(basename: string): void {
  window.__theralinkSpa = { panel: 'physio', basename, echo: null, rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 } };
}

afterEach(() => {
  delete window.__theralinkSpa;
});

describe('shellPath', () => {
  it('strips the SPA basename, trailing slash or not', () => {
    serveAt('/app/');
    expect(shellPath('/app/physio-dashboard/patients')).toBe('/physio-dashboard/patients');
    expect(shellPath('/app')).toBe('/');
  });

  it('keeps the path when there is no basename or it does not match', () => {
    serveAt('');
    expect(shellPath('/physio-dashboard')).toBe('/physio-dashboard');
    serveAt('/app');
    expect(shellPath('/physio-dashboard')).toBe('/physio-dashboard');
  });
});

describe('pathMatches', () => {
  it('matches like Laravel request()->is(): * spans segments, the rest is literal', () => {
    expect(pathMatches('/physio-dashboard/patients*', '/physio-dashboard/patients/abc/cases')).toBe(true);
    expect(pathMatches('/physio-dashboard/*/edit', '/physio-dashboard/patients/abc/edit')).toBe(true);
    expect(pathMatches('/physio-dashboard/patients', '/physio-dashboard/patients-archive')).toBe(false);
    expect(pathMatches('/a.b', '/aXb')).toBe(false);
  });

  it('ignores trailing slashes on both sides, but not on the root', () => {
    expect(pathMatches('/physio-dashboard/', '/physio-dashboard')).toBe(true);
    expect(pathMatches('/physio-dashboard', '/physio-dashboard/')).toBe(true);
    expect(pathMatches('/', '/')).toBe(true);
  });

  it('is active when any pattern matches', () => {
    expect(isActivePath(['/admin-dashboard/blog*', '/admin-dashboard/leads'], '/admin-dashboard/leads')).toBe(true);
    expect(isActivePath(['/admin-dashboard/blog*'], '/admin-dashboard/leads')).toBe(false);
    expect(isActivePath([], '/admin-dashboard')).toBe(false);
  });
});

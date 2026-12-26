// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearSessionUiPrefs, readSessionPref, writeSessionPref } from './sessionStore';

beforeEach(() => {
  window.localStorage.clear();
  vi.useFakeTimers();
  vi.setSystemTime(new Date('2026-11-13T12:00:00.000Z'));
});

afterEach(() => {
  vi.useRealTimers();
  window.localStorage.clear();
});

describe('sessionStore', () => {
  it('writes and reads a pref under physio.session.*', () => {
    writeSessionPref('income-statement.view', 'analytics');
    expect(readSessionPref('income-statement.view')).toBe('analytics');
    expect(window.localStorage.getItem('physio.session.income-statement.view')).toContain('analytics');
  });

  it('rejects a value outside the allow-list', () => {
    writeSessionPref('income-statement.view', 'analytics');
    expect(readSessionPref('income-statement.view', ['sessions', 'accounting'] as const)).toBeNull();
  });

  it('expires after one day and removes the key', () => {
    writeSessionPref('income-statement.view', 'accounting');
    vi.setSystemTime(new Date('2026-11-14T12:00:01.000Z'));
    expect(readSessionPref('income-statement.view')).toBeNull();
    expect(window.localStorage.getItem('physio.session.income-statement.view')).toBeNull();
  });

  it('clears every session pref on logout', () => {
    writeSessionPref('income-statement.view', 'analytics');
    window.localStorage.setItem('physio.nav.clinic', 'true');
    clearSessionUiPrefs();
    expect(window.localStorage.getItem('physio.session.income-statement.view')).toBeNull();
    expect(window.localStorage.getItem('physio.nav.clinic')).toBe('true');
  });
});

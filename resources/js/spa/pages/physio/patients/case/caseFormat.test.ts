import { describe, expect, it } from 'vitest';
import type { CaseSessionCard, PainProgressionPoint } from '@/lib/api/physio/cases';
import { emptyCount, openSessionIndex, painTrendSummary, sessionDay, sessionsNewestFirst, timelineDate } from './caseFormat';

const session = (id: string, date: string | null, ordinal: number | null): CaseSessionCard => ({ id, date, date_label: '', duration: null, pain_before: null, pain_after: null, case_ordinal: ordinal });
const point = (before: number | null, after: number | null): PainProgressionPoint => ({ label: '', ordinal: 1, before, after, progression: null });

describe('caseFormat', () => {
  it('pads the day of a timeline date', () => {
    expect(timelineDate('May 1, 2026')).toBe('May 01, 2026');
    expect(timelineDate('May 12, 2026')).toBe('May 12, 2026');
  });

  it('sorts sessions by date then ordinal, newest first, without mutating', () => {
    const input = [session('a', '2026-05-01', 1), session('b', '2026-05-03', 2), session('c', '2026-05-03', 3), session('d', null, null)];
    expect(sessionsNewestFirst(input).map((s) => s.id)).toEqual(['c', 'b', 'a', 'd']);
    expect(input.map((s) => s.id)).toEqual(['a', 'b', 'c', 'd']);
  });

  it('finds the open session by id, or by case ordinal for a stale id, and -1 for none', () => {
    const list = [session('c', '2026-05-03', 3), session('b', '2026-05-02', 2)];
    expect(openSessionIndex(list, 'b', null)).toBe(1);
    expect(openSessionIndex(list, 'stale', 3)).toBe(0);
    expect(openSessionIndex(list, 'stale', null)).toBe(-1);
    expect(openSessionIndex(list, '', 3)).toBe(-1);
  });

  it("reads a session's day, or nothing without one", () => {
    expect(sessionDay({ ...session('a', '2026-05-09', 1), date_label: 'May 9, 2026' }, 'en')).toBe('May 9, 2026');
    expect(sessionDay(session('a', null, 1), 'en')).toBe('');
  });

  it('summarises the pain trend with fallbacks', () => {
    expect(painTrendSummary([])).toBeNull();
    expect(painTrendSummary([point(null, 6), point(5, 4), point(3, null)])).toEqual({ from: 6, to: 3, count: 3 });
  });

  it('counts null and blank form fields', () => {
    expect(emptyCount({ personal: 'x', work: null, leisure: '  ', devices: '' })).toBe(3);
    expect(emptyCount({ personal: 'a', work: 'b', leisure: 'c', devices: 'd' })).toBe(0);
  });
});

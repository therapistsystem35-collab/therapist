import { describe, expect, it } from 'vitest';
import type { CaseSessionCard, PainProgressionPoint } from '@/lib/api/physio/cases';
import {
  ACTIVITY_ROW_ORDER,
  MEDICAL_HISTORY_ORDER,
  emptyCount,
  fieldKey,
  noteBlockTitles,
  noteLabelSets,
  openSessionIndex,
  orderByKey,
  painTrendSummary,
  referralSections,
  sessionDay,
  sessionsNewestFirst,
  timelineDate,
} from './caseFormat';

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
    expect(openSessionIndex(list, 'b', 3)).toBe(1);
    expect(openSessionIndex(list, 'stale', 3)).toBe(0);
    expect(openSessionIndex(list, 'stale', null)).toBe(-1);
    expect(openSessionIndex(list, '', 3)).toBe(-1);
  });

  it("reads a session's day, or nothing without one", () => {
    expect(sessionDay({ ...session('a', '2026-05-09', 1), date_label: 'May 9, 2026' }, 'en')).toBe('May 9, 2026');
    expect(sessionDay(session('a', null, 1), 'en')).toBe('');
  });

  it('never substitutes after-treatment pain for missing before-treatment pain', () => {
    expect(painTrendSummary([])).toBeNull();
    expect(painTrendSummary([point(null, 6), point(5, 4), point(3, null)])?.replace(/[\u2066\u2069]/g, '')).toContain('Before treatment: — → 3 /10 across 3 sessions');
  });

  it('counts null and blank form fields', () => {
    expect(emptyCount({ personal: 'x', work: null, leisure: '  ', devices: '' })).toBe(3);
    expect(emptyCount({ personal: 'a', work: 'b', leisure: 'c', devices: 'd' })).toBe(0);
  });

  it('maps a server label to its key, or null for an unknown one', () => {
    expect(fieldKey('Chief Complaint')).toBe('referral_chief_complaint');
    expect(fieldKey('Smoking')).toBeNull();
  });

  it('orders fields by key, unknown labels after in server order, without mutating', () => {
    const input = [{ label: 'Smoking' }, { label: 'Medication' }, { label: 'Other' }, { label: 'Past Medical History' }];
    expect(orderByKey(input, MEDICAL_HISTORY_ORDER).map((f) => f.label)).toEqual(['Past Medical History', 'Medication', 'Smoking', 'Other']);
    expect(input.map((f) => f.label)).toEqual(['Smoking', 'Medication', 'Other', 'Past Medical History']);
    expect(orderByKey([{ label: 'Leisure Activities' }, { label: 'Personal Activities' }, { label: 'Occupational / Work Activities' }], ACTIVITY_ROW_ORDER).map((f) => f.label)).toEqual([
      'Occupational / Work Activities',
      'Personal Activities',
      'Leisure Activities',
    ]);
  });

  it('splits the referral into facts, the lead and two groups without mutating', () => {
    const input = [
      { label: 'Smoking' },
      { label: 'Medication' },
      { label: 'Referred by Dr.' },
      { label: 'Referral Diagnosis' },
      { label: 'Date of referral' },
      { label: 'Family History' },
      { label: 'Chief Complaint' },
    ];
    const sections = referralSections(input);
    expect(sections.referredBy?.label).toBe('Referred by Dr.');
    expect(sections.date?.label).toBe('Date of referral');
    expect(sections.lead?.label).toBe('Referral Diagnosis');
    expect(sections.referral.map((f) => f.label)).toEqual(['Chief Complaint']);
    expect(sections.history.map((f) => f.label)).toEqual(['Family History', 'Medication', 'Smoking']);
    expect(input).toHaveLength(7);
    expect(referralSections([{ label: 'Smoking' }])).toEqual({ referral: [], history: [{ label: 'Smoking' }] });
  });

  it('reads one label list per block kind and one title per alert kind', () => {
    const sets = noteLabelSets();
    expect(Object.keys(sets)).toEqual(['precautions', 'red_flags', 'goals', 'plan']);
    expect(Object.values(sets).every((list) => Array.isArray(list))).toBe(true);
    expect(Object.keys(noteBlockTitles())).toEqual(['precautions', 'red_flags', 'goals']);
  });
});

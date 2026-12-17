import type { SessionExerciseRow, SessionPanelData } from '@/lib/api/physio/caseSession';

export const COMPARE_ROWS = ['date', 'duration', 'pain', 'notes', 'feedback', 'treatment', 'exercises', 'payment', 'assessments'] as const;
export type CompareRowKey = (typeof COMPARE_ROWS)[number];

const clean = (value: string | null | undefined): string => (value ?? '').trim();

/** The older session first: lower case ordinal on the start side (ties and unknown ordinals keep the given order). */
export function olderFirst<T extends { case_ordinal: number | null }>(first: T, second: T): [T, T] {
  return first.case_ordinal !== null && second.case_ordinal !== null && first.case_ordinal > second.case_ordinal ? [second, first] : [first, second];
}

export type ExerciseMatch = {
  /** The row of the older session (`a`) and of the newer one (`b`); null where the session has none. */
  a: SessionExerciseRow | null;
  b: SessionExerciseRow | null;
  status: 'same' | 'changed' | 'added' | 'removed';
};

const dose = (row: SessionExerciseRow): string =>
  [row.sets, row.reps, row.weight, row.duration_seconds, row.times_per_day, row.days_per_week].map((value) => value ?? '').join('|');

/**
 * Exercises matched by name and side. The same name and side more than once in a session are matched in order (1st with
 * 1st, …), and an extra one is added or removed, never dropped. The older session's rows come first, in its order, then
 * the newer session's additions.
 */
export function matchExercises(a: SessionExerciseRow[], b: SessionExerciseRow[]): ExerciseMatch[] {
  const key = (row: SessionExerciseRow) => `${row.name.trim().toLocaleLowerCase()}\u0000${row.side ?? ''}`;
  const queues = new Map<string, SessionExerciseRow[]>();
  for (const row of b) queues.set(key(row), [...(queues.get(key(row)) ?? []), row]);

  const matches: ExerciseMatch[] = a.map((row) => {
    const partner = queues.get(key(row))?.shift() ?? null;
    return { a: row, b: partner, status: partner === null ? 'removed' : dose(row) === dose(partner) ? 'same' : 'changed' };
  });
  const used = new Set(matches.flatMap((match) => (match.b === null ? [] : [match.b])));

  return [...matches, ...b.filter((row) => !used.has(row)).map((row): ExerciseMatch => ({ a: null, b: row, status: 'added' }))];
}

/** Which rows differ between the older (`a`) and the newer (`b`) session. The date always differs, so it is never flagged. */
export function changedRows(a: SessionPanelData, b: SessionPanelData, exercises: ExerciseMatch[]): Record<CompareRowKey, boolean> {
  const templates = (session: SessionPanelData) => session.templates.map((template) => `${template.name}|${template.filled ? 1 : 0}`).sort().join('\u0000');

  return {
    date: false,
    duration: (a.duration ?? null) !== (b.duration ?? null),
    pain: a.pain_before !== b.pain_before || a.pain_after !== b.pain_after,
    notes: clean(a.notes) !== clean(b.notes),
    feedback: clean(a.feedback) !== clean(b.feedback),
    treatment: clean(a.treatment) !== clean(b.treatment),
    exercises: exercises.some((match) => match.status !== 'same'),
    payment: a.payment.count !== b.payment.count || a.payment.total !== b.payment.total,
    assessments: templates(a) !== templates(b),
  };
}

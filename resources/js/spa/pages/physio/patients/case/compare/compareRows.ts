import type { ProgressSeries } from '@/lib/api/physio/caseProgress';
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
  check?: boolean;
  status: 'same' | 'changed' | 'added' | 'removed';
};

export const doseFields = ['sets', 'reps', 'duration_seconds', 'weight', 'times_per_day', 'days_per_week', 'side', 'equipment', 'notes'] as const;

export function fieldChanged(a: SessionExerciseRow, b: SessionExerciseRow, field: (typeof doseFields)[number]) {
  if (field === 'notes' || field === 'equipment') return clean(a[field]) !== clean(b[field]);
  return a[field] !== b[field];
}

/** Reserve same-side matches before considering a single unambiguous side change. */
export function matchExercises(a: SessionExerciseRow[], b: SessionExerciseRow[]): ExerciseMatch[] {
  const name = (row: SessionExerciseRow) => row.name.trim().toLowerCase();
  const remaining = new Set(b);
  const pairs = new Map<SessionExerciseRow, SessionExerciseRow>();
  const check = new Set<SessionExerciseRow>();
  for (const row of a) {
    const same = (other: SessionExerciseRow) => name(row) === name(other) && row.side === other.side;
    const partner = b.find((other) => remaining.has(other) && same(other));
    if (a.filter(same).length > 1 || b.filter(same).length > 1) check.add(row);
    if (partner) {
      pairs.set(row, partner);
      remaining.delete(partner);
    }
  }
  const unmatched = a.filter((row) => !pairs.has(row));
  for (const row of unmatched) {
    const same = (other: SessionExerciseRow) => name(row) === name(other);
    const candidates = [...remaining].filter(same);
    if (candidates.length > 1 || unmatched.filter(same).length > 1) {
      check.add(row);
      candidates.forEach((item) => check.add(item));
    }
    const partner = candidates[0];
    if (partner) {
      pairs.set(row, partner);
      remaining.delete(partner);
    }
  }
  const result = a.map((row): ExerciseMatch => {
    const other = pairs.get(row);
    return {
      a: row,
      b: other ?? null,
      check: check.has(row),
      status: !other ? 'removed' : doseFields.some((key) => fieldChanged(row, other, key)) ? 'changed' : 'same',
    };
  });
  return result.concat([...remaining].map((row): ExerciseMatch => ({ a: null, b: row, status: 'added', check: check.has(row) })));
}

export function paymentDifference(from: string, to: string) {
  // CurrencyFormatter emits USD with two decimals or whole LBP, both with comma grouping.
  const amount = (v: string) => Number(v.replace(/[$,]| L\.L$/g, ''));
  const diff = delta(amount(from), amount(to));
  if (!diff || !Number.isFinite(Number(diff))) return null;
  const sign = Number(diff) < 0 ? '−' : Number(diff) > 0 ? '+' : '';
  const magnitude = Math.abs(Number(diff));
  return sign + (to.startsWith('$') ? '$' + magnitude.toFixed(2) : magnitude.toLocaleString('en-US') + ' L.L');
}

export function delta(from: number | null, to: number | null) {
  if (from === null || to === null) return null;
  const change = Number((to - from).toFixed(4));
  return change > 0 ? '+' + change : String(change);
}

/** Never borrow an unlinked case measurement, even if it has the same date. */
export function pairedMeasurements(series: ProgressSeries, a: number | null, b: number | null) {
  if (a === null || b === null) return null;
  const latest = (ordinal: number) => series.entries.filter((entry) => entry.session_ordinal === ordinal).at(-1);
  const first = latest(a);
  const second = latest(b);
  if (!first || !second) return null;
  const rows = series.rows.flatMap((row) =>
    series.columns.flatMap((side) => {
      const from = first.values[row.key]?.[side.key];
      const to = second.values[row.key]?.[side.key];
      if (from == null || to == null) return [];
      return [{ name: row.label + ' · ' + side.label, from, to }];
    }),
  );
  return rows.length ? { series, first, second, rows } : null;
}

/** Which rows differ between the older (`a`) and the newer (`b`) session. The date always differs, so it is never flagged. */
export function changedRows(a: SessionPanelData, b: SessionPanelData, exercises: ExerciseMatch[]): Record<CompareRowKey, boolean> {
  const templates = (session: SessionPanelData) =>
    session.templates
      .map((template) => `${template.name}|${template.filled ? 1 : 0}`)
      .sort()
      .join('\u0000');

  return {
    date: false,
    duration: (a.duration ?? null) !== (b.duration ?? null),
    pain: a.pain_before !== b.pain_before || a.pain_after !== b.pain_after,
    notes: clean(a.notes) !== clean(b.notes),
    feedback: clean(a.feedback) !== clean(b.feedback),
    treatment: clean(a.treatment) !== clean(b.treatment),
    exercises: exercises.some((match) => match.status !== 'same' || match.check),
    payment: a.payment.count !== b.payment.count || a.payment.total !== b.payment.total,
    assessments: templates(a) !== templates(b),
  };
}

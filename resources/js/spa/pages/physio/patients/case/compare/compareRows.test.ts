import { describe, expect, it } from 'vitest';
import type { ProgressSeries } from '@/lib/api/physio/caseProgress';
import { exercise } from '../session/testing';
import { delta, matchExercises, pairedMeasurements } from './compareRows';

describe('comparison prescriptions', () => {
  const row = (id: string, overrides: Parameters<typeof exercise>[2] = {}) => exercise(id, 'Bridge', { ...overrides });

  it('keeps changed side, dose, equipment and instructions on one exercise', () => {
    for (const change of [{ side: null }, { reps: 8 }, { equipment: null }, { notes: 'Faster' }]) {
      const result = matchExercises([row('a')], [row('b', change)]);
      expect(result.map((pair) => pair.status)).toEqual(['changed']);
    }
  });

  it('reserves exact matches even if reordered, and flags ambiguous sides', () => {
    const result = matchExercises([row('a'), row('b', { side: 'right' })], [row('c', { side: 'right' }), row('d', { side: null })]);
    expect(result.map((pair) => pair.b?.id)).toEqual(['d', 'c']);
    expect(matchExercises([row('a'), row('b', { side: 'right' })], [row('c', { side: null })]).map((pair) => pair.status)).toEqual([
      'changed',
      'removed',
    ]);
  });

  it('pairs duplicate names in order and flags ambiguous changes', () => {
    const matches = matchExercises([row('a'), row('b')], [exercise('c', ' BRIDGE '), row('d')]);
    expect(matches.map((m) => [m.b?.id, m.check])).toEqual([
      ['c', true],
      ['d', true],
    ]);
  });

  it('preserves zero and missing values and rounds decimal differences', () => {
    expect(delta(1, 0)).toBe('-1');
    expect(delta(null, 0)).toBeNull();
    expect(delta(1.1, 1.2)).toBe('+0.1');
  });
});

it('pairs the latest measurements from the selected sessions only, including zero', () => {
  const entry = (session_ordinal: number | null, left: number) => ({
    session_ordinal,
    filled_at: '',
    date: '',
    date_label: '',
    values: { neck: { left, right: null } },
  });
  const series: ProgressSeries = {
    available: true,
    template_name: 'ROM',
    unit: '°',
    min: 0,
    max: 360,
    rows: [{ key: 'neck', label: 'Neck' }],
    columns: [
      { key: 'left', label: 'Left' },
      { key: 'right', label: 'Right' },
    ],
    entries: [entry(1, 0), entry(2, 5), entry(2, 10), entry(null, 20)],
  };
  expect(pairedMeasurements(series, 1, 2)?.rows).toEqual([{ name: 'Neck · Left', from: 0, to: 10 }]);
  expect(pairedMeasurements(series, 1, 3)).toBeNull();
  expect(pairedMeasurements(series, null, 2)).toBeNull();
});

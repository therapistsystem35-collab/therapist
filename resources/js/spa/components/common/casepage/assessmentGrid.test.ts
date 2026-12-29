import { describe, expect, it } from 'vitest';
import { type GridSeries, canCompare, cellInvalid, comparable, compareCells, emptyCells, gridAnswer, gridCells, largestGap, measuredCount, measurementGrid, notableGap, previousValues, rowGap, sameCells } from './assessmentGrid';

const JOINTS = ['neck', 'shoulder', 'elbow', 'wrist', 'hip', 'knee', 'ankle'];
const MUSCLES = ['deltoid', 'bicep', 'tricep', 'hamstring', 'quadricep', 'gastroc', 'abd'];

const gridSchema = (rows: string[], extra: Record<string, unknown> = {}) => ({
  pages: [{
    elements: [{
      type: 'matrixdropdown',
      name: 'field_9',
      columns: [{ name: 'left', title: 'Left', min: 0, max: 360 }, { name: 'right', title: 'Right', min: 0, max: 360 }],
      rows: rows.map((value) => ({ value, text: value.toUpperCase() })),
      ...extra,
    }],
  }],
});

const rom = measurementGrid(gridSchema(JOINTS))!;

const series = (entries: Array<{ filled_at: string; values: Record<string, Record<string, number | null>> }>, unit = '°'): GridSeries => ({
  rows: JOINTS.map((key) => ({ key, label: key })),
  unit,
  entries: entries,
});

describe('measurementGrid', () => {
  it('reads the ROM grid: name, unit, rows, both sides and the scale', () => {
    expect(rom).toEqual({
      name: 'field_9',
      unit: '°',
      rows: JOINTS.map((key) => ({ key, label: key.toUpperCase() })),
      columns: [{ key: 'left', label: 'Left' }, { key: 'right', label: 'Right' }],
      min: 0,
      max: 360,
    });
  });

  it('reads the strength grid as /5', () => {
    expect(measurementGrid(gridSchema(MUSCLES))?.unit).toBe('/5');
  });

  it('is null for any other grid, a second question, a third column or a second page', () => {
    expect(measurementGrid(gridSchema(['a', 'b']))).toBeNull();
    expect(measurementGrid({ pages: [{ elements: [...gridSchema(JOINTS).pages[0]!.elements, { type: 'text', name: 'field_2' }] }] })).toBeNull();
    expect(measurementGrid(gridSchema(JOINTS, { columns: [{ name: 'a' }, { name: 'b' }, { name: 'c' }] }))).toBeNull();
    expect(measurementGrid({ pages: [...gridSchema(JOINTS).pages, { elements: [] }] })).toBeNull();
    expect(measurementGrid({})).toBeNull();
  });
});

describe('grid cells', () => {
  it('turns the saved answer into text cells, every cell present, and reads PHP’s empty [] as blank', () => {
    const cells = gridCells(rom, { field_9: { knee: { left: 95, right: '135' } } });
    expect(cells.knee).toEqual({ left: '95', right: '135' });
    expect(cells.neck).toEqual({ left: '', right: '' });
    expect(gridCells(rom, { field_9: [] })).toEqual(emptyCells(rom));
  });

  it('counts the measured cells and the gap between the sides', () => {
    const cells = gridCells(rom, { field_9: { knee: { left: '95', right: '135' }, hip: { left: '115', right: '120' }, neck: { left: '70' } } });
    expect(measuredCount(rom, cells)).toEqual({ measured: 5, total: 14 });
    expect(rowGap(rom, cells, 'knee')).toBe(40);
    expect(rowGap(rom, cells, 'neck')).toBeNull();
    expect(largestGap(rom, cells)).toEqual({ row: { key: 'knee', label: 'KNEE' }, gap: 40 });
    expect(largestGap(rom, emptyCells(rom))).toBeNull();
  });

  it('keeps the first row on a tie for the widest gap', () => {
    const cells = gridCells(rom, { field_9: { hip: { left: '10', right: '20' }, knee: { left: '20', right: '10' } } });
    expect(largestGap(rom, cells)?.row.key).toBe('hip');
  });

  it('calls a gap notable from 10° of motion or one grade of strength', () => {
    const strength = measurementGrid(gridSchema(MUSCLES))!;
    expect([notableGap(rom, 9), notableGap(rom, 10), notableGap(rom, null)]).toEqual([false, true, false]);
    expect([notableGap(strength, 0.5), notableGap(strength, 1)]).toEqual([false, true]);
  });

  it('flags text that is not a number or is off the scale, never a blank', () => {
    expect(['', '  ', '0', '360', '-1', '361', 'abc', '12.5'].map((value) => cellInvalid(rom, value))).toEqual([false, false, false, false, true, true, true, false]);
  });

  it('builds the saved answer with numbers, leaves blanks out and keeps bad text for the server to reject', () => {
    expect(gridAnswer({ hip: { left: ' 118 ', right: '' }, knee: { left: 'x', right: '12.5' }, neck: { left: '', right: '' } })).toEqual({
      hip: { left: 118 },
      knee: { left: 'x', right: 12.5 },
    });
  });

  it('compares cells by their trimmed text', () => {
    expect(sameCells({ hip: { left: '1 ' } }, { hip: { left: '1', right: '' } })).toBe(true);
    expect(sameCells({ hip: { left: '1' } }, { hip: { left: '2' } })).toBe(false);
  });
});

describe('previousValues', () => {
  const earlier = { filled_at: '2026-12-01T10:00:00+00:00', values: { knee: { left: 80, right: 130 } } };
  const later = { filled_at: '2026-12-28T20:58:00+00:00', values: { knee: { left: 95, right: 135 } } };

  it('takes the last form for one not filled yet, and the one before for a filled form', () => {
    expect(previousValues(rom, series([earlier, later]), null)).toEqual(later.values);
    expect(previousValues(rom, series([earlier, later]), later.filled_at)).toEqual(earlier.values);
    expect(previousValues(rom, series([earlier, later]), earlier.filled_at)).toBeNull();
  });

  it('is null without a series or for another grid', () => {
    expect(previousValues(rom, undefined, null)).toBeNull();
    expect(previousValues(rom, series([later], '/5'), null)).toBeNull();
  });
});

describe('comparison', () => {
  it('lists each recorded side, earlier against later, with the signed change', () => {
    const from = gridCells(rom, { field_9: { knee: { left: '95', right: '135' }, hip: { left: '115' } } });
    const to = gridCells(rom, { field_9: { knee: { left: '110', right: '135' }, neck: { right: '70' } } });
    expect(compareCells(rom, from, to)).toEqual([
      { key: 'neck.right', label: 'NECK · Right', from: null, to: 70, delta: null, changed: true },
      { key: 'hip.left', label: 'HIP · Left', from: 115, to: null, delta: null, changed: true },
      { key: 'knee.left', label: 'KNEE · Left', from: 95, to: 110, delta: 15, changed: true },
      { key: 'knee.right', label: 'KNEE · Right', from: 135, to: 135, delta: 0, changed: false },
    ]);
  });

  const rows = [
    { id: 'r3', name: 'ROM', filled: false, filled_at_label: null },
    { id: 'r2', name: 'ROM', filled: true, filled_at_label: 'Dec 28' },
    { id: 's1', name: 'Strength', filled: false, filled_at_label: 'Dec 20' },
    { id: 'r1', name: 'ROM', filled: true, filled_at_label: 'Dec 1' },
  ];

  it('offers only forms with answers, then only forms of the first pick’s template', () => {
    expect(rows.map((row) => comparable(rows, [], row))).toEqual([false, true, true, true]);
    expect(rows.map((row) => comparable(rows, ['r2'], row))).toEqual([false, true, false, true]);
    expect(rows.map((row) => comparable(rows, ['s1'], row))).toEqual([false, false, true, false]);
  });

  it('can compare once a template has two forms with answers', () => {
    expect(canCompare(rows)).toBe(true);
    expect(canCompare(rows.filter((row) => row.id !== 'r1'))).toBe(false);
  });
});

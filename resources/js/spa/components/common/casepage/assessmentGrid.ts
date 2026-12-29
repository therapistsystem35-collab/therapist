import { measurementUnit } from '@/components/common/canvas/survey/measurementGrid';

/**
 * The Assessments tab's measurement grid: a template that is one two-column grid (the seeded ROM and strength
 * assessments: a row per joint or muscle, a column per side) is shown and filled as a plain table with a gap column
 * and the previous form's values; every other template goes through SurveyJS.
 */

export type GridLabel = { key: string; label: string };

/** A Progress series of a grid (the case Progress API's ROM or strength series): its unit, rows and forms, oldest first. */
export type GridSeries = {
  unit: string;
  rows: GridLabel[];
  entries: Array<{ filled_at: string; values: Record<string, Record<string, number | null>> }>;
};

export type MeasurementGrid = {
  /** The answer key, `field_{id}`. */
  name: string;
  unit: '°' | '/5';
  rows: GridLabel[];
  /** Exactly two: the left and the right side. */
  columns: [GridLabel, GridLabel];
  min: number | null;
  max: number | null;
};

/** The values being typed, `cells[row][column]`, kept as text so a half-typed number survives. */
export type GridCells = Record<string, Record<string, string>>;

type Element = Record<string, unknown> & { type?: string };

const finite = (value: unknown): number | null => {
  if (value === null || value === undefined || value === '') return null;
  const number = typeof value === 'number' ? value : Number(String(value).trim());
  return Number.isFinite(number) ? number : null;
};

/** The grid when the schema is a single ROM or strength grid of two columns, else null. */
export function measurementGrid(schema: Record<string, unknown>): MeasurementGrid | null {
  const pages = Array.isArray(schema.pages) ? (schema.pages as Array<{ elements?: Element[] }>) : [];
  const elements = pages.length === 1 ? (pages[0]?.elements ?? []) : [];
  const field = elements.length === 1 ? elements[0] : undefined;
  const unit = measurementUnit(field);
  if (!field || !unit || typeof field.name !== 'string' || !Array.isArray(field.columns) || field.columns.length !== 2) return null;

  const columns = (field.columns as Array<Record<string, unknown>>).map((column) => ({
    key: String(column.name ?? ''),
    label: String(column.title ?? column.name ?? ''),
  }));
  const rows = (field.rows as Array<Record<string, unknown>>).map((row) => ({ key: String(row.value ?? ''), label: String(row.text ?? row.value ?? '') }));
  const first = (field.columns as Array<Record<string, unknown>>)[0];

  return { name: field.name, unit, rows, columns: [columns[0]!, columns[1]!], min: finite(first?.min), max: finite(first?.max) };
}

/** The saved answer as text cells; an empty grid comes from PHP as `[]`. */
export function gridCells(grid: MeasurementGrid, answers: Record<string, unknown>): GridCells {
  const saved = answers[grid.name];
  const source = saved !== null && typeof saved === 'object' && !Array.isArray(saved) ? (saved as Record<string, unknown>) : {};
  const cells: GridCells = {};
  for (const row of grid.rows) {
    const values = source[row.key];
    cells[row.key] = {};
    for (const column of grid.columns) {
      const value = values !== null && typeof values === 'object' ? (values as Record<string, unknown>)[column.key] : undefined;
      cells[row.key]![column.key] = value === null || value === undefined ? '' : String(value);
    }
  }
  return cells;
}

/** The cell as a number, null when blank or not a number. */
export const cellValue = (cells: GridCells, row: string, column: string): number | null => finite(cells[row]?.[column]);

/** A typed value that is not a number, or outside the grid's scale. */
export function cellInvalid(grid: MeasurementGrid, text: string | undefined): boolean {
  if (text === undefined || text.trim() === '') return false;
  const value = finite(text);
  return value === null || (grid.min !== null && value < grid.min) || (grid.max !== null && value > grid.max);
}

/** How many cells hold a number, of all the cells. */
export function measuredCount(grid: MeasurementGrid, cells: GridCells): { measured: number; total: number } {
  let measured = 0;
  for (const row of grid.rows) {
    for (const column of grid.columns) {
      if (cellValue(cells, row.key, column.key) !== null) measured += 1;
    }
  }
  return { measured, total: grid.rows.length * grid.columns.length };
}

/** The absolute difference between the two sides, null unless both are recorded. */
export function rowGap(grid: MeasurementGrid, cells: GridCells, row: string): number | null {
  const left = cellValue(cells, row, grid.columns[0].key);
  const right = cellValue(cells, row, grid.columns[1].key);
  return left === null || right === null ? null : Math.abs(left - right);
}

/** The row with the widest gap (the first one on a tie); null when no row has both sides. */
export function largestGap(grid: MeasurementGrid, cells: GridCells): { row: GridLabel; gap: number } | null {
  let best: { row: GridLabel; gap: number } | null = null;
  for (const row of grid.rows) {
    const gap = rowGap(grid, cells, row.key);
    if (gap !== null && (best === null || gap > best.gap)) best = { row, gap };
  }
  return best;
}

/** A side-to-side gap worth a look: 10° and more of motion, a whole grade and more of strength. */
export const notableGap = (grid: MeasurementGrid, gap: number | null): boolean => gap !== null && gap >= (grid.unit === '°' ? 10 : 1);

/**
 * The values of the form filled before this one, from the Progress series of the same grid (oldest first): the last
 * form filled before `filledAt`, or the last of all for a form not filled yet. Null when there is none, or when the
 * series is of another grid.
 */
export function previousValues(grid: MeasurementGrid, series: GridSeries | undefined, filledAt: string | null): Record<string, Record<string, number | null>> | null {
  if (!series || series.unit !== grid.unit || !grid.rows.some((row) => series.rows.some((other) => other.key === row.key))) return null;
  const before = filledAt === null ? Infinity : Date.parse(filledAt);
  const earlier = series.entries.filter((entry) => Number.isNaN(before) || Date.parse(entry.filled_at) < before);
  return earlier[earlier.length - 1]?.values ?? null;
}

/** The cells as the grid answer the API stores: numbers where they parse, blanks left out, other text kept for the server to reject. */
export function gridAnswer(cells: GridCells): Record<string, Record<string, number | string>> {
  const answer: Record<string, Record<string, number | string>> = {};
  for (const [row, values] of Object.entries(cells)) {
    for (const [column, text] of Object.entries(values)) {
      const trimmed = text.trim();
      if (trimmed === '') continue;
      const value = finite(trimmed);
      (answer[row] ??= {})[column] = value ?? trimmed;
    }
  }
  return answer;
}

/** Whether two sets of cells hold the same text, ignoring surrounding spaces. */
export function sameCells(a: GridCells, b: GridCells): boolean {
  const keys = new Set([...Object.keys(a), ...Object.keys(b)]);
  for (const row of keys) {
    const columns = new Set([...Object.keys(a[row] ?? {}), ...Object.keys(b[row] ?? {})]);
    for (const column of columns) {
      if ((a[row]?.[column] ?? '').trim() !== (b[row]?.[column] ?? '').trim()) return false;
    }
  }
  return true;
}

/** Every cell blank. */
export function emptyCells(grid: MeasurementGrid): GridCells {
  return Object.fromEntries(grid.rows.map((row) => [row.key, Object.fromEntries(grid.columns.map((column) => [column.key, '']))]));
}

export type CellChange = { key: string; label: string; from: number | null; to: number | null; delta: number | null; changed: boolean };

/**
 * One line per joint (or muscle) and side recorded in either form, earlier (`from`) against later (`to`): "Knee ·
 * Left", both values, the signed change (null unless both are recorded) and whether they differ.
 */
export function compareCells(grid: MeasurementGrid, from: GridCells, to: GridCells): CellChange[] {
  return grid.rows.flatMap((row) =>
    grid.columns.flatMap((column) => {
      const a = cellValue(from, row.key, column.key);
      const b = cellValue(to, row.key, column.key);
      if (a === null && b === null) return [];
      return [{ key: `${row.key}.${column.key}`, label: `${row.label} · ${column.label}`, from: a, to: b, delta: a === null || b === null ? null : b - a, changed: a !== b }];
    }),
  );
}

/** Which rows can be picked for a comparison: forms with stored answers, and once one is picked, only forms of its template (by name). */
export function comparable<Row extends { id: string; name: string; filled: boolean; filled_at_label: string | null }>(rows: Row[], picked: string[], row: Row): boolean {
  if (!row.filled && row.filled_at_label === null) return false;
  const first = rows.find((other) => other.id === picked[0]);
  return first === undefined || first.name === row.name;
}

/** Whether any template has two or more forms with stored answers, so Compare has something to pair. */
export function canCompare<Row extends { id: string; name: string; filled: boolean; filled_at_label: string | null }>(rows: Row[]): boolean {
  const counts = new Map<string, number>();
  for (const row of rows) {
    if (row.filled || row.filled_at_label !== null) counts.set(row.name, (counts.get(row.name) ?? 0) + 1);
  }
  return [...counts.values()].some((count) => count >= 2);
}

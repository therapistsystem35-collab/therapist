import type { ProgressSeries } from '@/lib/api/physio/caseProgress';

/** One point shape per joint, so a line is never told apart by colour alone (the chart tokens are only five). */
export const JOINT_SHAPES = ['circle', 'rect', 'triangle', 'rectRot', 'star', 'crossRot', 'rectRounded'] as const;
export type JointShape = (typeof JOINT_SHAPES)[number];

export const jointShape = (index: number): JointShape => JOINT_SHAPES[index % JOINT_SHAPES.length] ?? 'circle';
/** `--chart-1` … `--chart-5`, cycling. */
export const jointToken = (index: number): string => `--chart-${(index % 5) + 1}`;

const recorded = (value: number | null | undefined): value is number => typeof value === 'number';

/** The joints with at least one recorded value in any form. */
export function recordedJoints(series: ProgressSeries): string[] {
  return series.rows
    .filter((row) => series.entries.some((entry) => series.columns.some((column) => recorded(entry.values[row.key]?.[column.key]))))
    .map((row) => row.key);
}

/** Per joint and side: the first and the last recorded value (and the date label of the first), for those that differ. */
export type JointChange = { row: string; column: string; from: number; to: number; delta: number; since: string };

export function jointChanges(series: ProgressSeries): JointChange[] {
  const changes: JointChange[] = [];
  for (const row of series.rows) {
    for (const column of series.columns) {
      const points = series.entries
        .map((entry) => ({ value: entry.values[row.key]?.[column.key], label: entry.date_label }))
        .filter((point): point is { value: number; label: string } => recorded(point.value));
      const first = points[0];
      const last = points[points.length - 1];
      if (first !== undefined && last !== undefined && points.length > 1 && first.value !== last.value) {
        changes.push({ row: row.key, column: column.key, from: first.value, to: last.value, delta: last.value - first.value, since: first.label });
      }
    }
  }

  return changes;
}

/** The joint and side that moved the most between the first and the last recorded value; null when nothing moved. */
export function largestChange(series: ProgressSeries): JointChange | null {
  return jointChanges(series).reduce<JointChange | null>((best, change) => (best === null || Math.abs(change.delta) > Math.abs(best.delta) ? change : best), null);
}

/** The joints shown at first: those whose value changed, else every recorded joint. */
export function defaultJoints(series: ProgressSeries): string[] {
  const changed = new Set(jointChanges(series).map((change) => change.row));
  const joints = recordedJoints(series);
  const moved = joints.filter((row) => changed.has(row));

  return moved.length > 0 ? moved : joints;
}

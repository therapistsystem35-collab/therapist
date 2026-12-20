import type { ReactNode } from 'react';
import { jointShape, jointToken, type JointShape } from './progressModel';
import type { ProgressLine } from './progressChart';

const SHAPE: Record<JointShape, () => ReactNode> = {
  circle: () => <circle cx="12" cy="5" r="3" fill="currentColor" />,
  rect: () => <rect x="9" y="2" width="6" height="6" fill="currentColor" />,
  triangle: () => <polygon points="12,1.5 15.5,8 8.5,8" fill="currentColor" />,
  rectRot: () => <polygon points="12,0.5 16.5,5 12,9.5 7.5,5" fill="currentColor" />,
  star: () => <polygon points="12,0.5 13.5,3.7 17,4.1 14.4,6.4 15.1,9.8 12,8.1 8.9,9.8 9.6,6.4 7,4.1 10.5,3.7" fill="currentColor" />,
  crossRot: () => <path d="M9 2l6 6M15 2l-6 6" stroke="currentColor" strokeWidth="2" fill="none" />,
  rectRounded: () => <rect x="9" y="2" width="6" height="6" rx="1.8" fill="currentColor" />,
};

/** The line's key as drawn on the chart: its point shape on a solid (left) or dashed (right) line, in the side's chart token. */
export function Marker({ dashed }: { dashed: boolean }) {
  return (
    <svg aria-hidden="true" width="24" height="10" viewBox="0 0 24 10" className="shrink-0" style={{ color: `var(${jointToken(dashed ? 2 : 0)})` }}>
      <line x1="0" y1="5" x2="24" y2="5" stroke="currentColor" strokeWidth="2" strokeDasharray={dashed ? '5 4' : undefined} />
      {SHAPE[jointShape(dashed ? 1 : 0)]()}
    </svg>
  );
}

export function ProgressLegend({
  label,
  latestLabel,
  changeLabel,
  readings,
}: {
  label: string;
  latestLabel: string;
  changeLabel: string;
  readings: { line: ProgressLine; latest: string; date: string; delta: string }[];
}) {
  return (
    <ul aria-label={label} className="m-0 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-sm tabular-nums">
      {readings.map(({ line, latest, date, delta }) => (
        <li key={line.column} className="inline-flex items-center gap-1.5">
          <Marker dashed={line.dashed} />
          <span className="text-field-label-foreground">{line.columnLabel}</span>
          <span className="sr-only">
            {latestLabel} {date}
          </span>
          <bdi dir="ltr" className="font-semibold">
            {latest}
          </bdi>
          <span className="sr-only">{changeLabel}</span>
          <bdi dir="ltr" className="rounded-md bg-primary-soft px-1.5 py-0.5 text-xs font-medium text-primary-ink">
            {delta}
          </bdi>
        </li>
      ))}
    </ul>
  );
}

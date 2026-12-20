import type { CSSProperties, MouseEvent } from 'react';
import { cn } from '@/lib/cn';

const MARKER = {
  base: 'pointer-events-none absolute top-(--pm-top) left-(--pm-left) size-[10px] -translate-x-1/2 -translate-y-1/2 rounded-[50%]',
  thumb: 'size-[6px]',
} as const;

const SEVERITY: Record<string, string> = {
  mild: 'bg-severity-mild-border',
  moderate: 'bg-severity-moderate-border',
  severe: 'bg-severity-severe-border',
};

const CANVAS = {
  thumb: 'relative w-[100px] max-w-full overflow-hidden rounded-[0.5rem] border border-border upto-767:w-[88px] [html[data-theme=dark][data-portal=physio]_&]:bg-muted',
  editor: 'relative w-full max-w-[480px] cursor-crosshair touch-none upto-767:max-w-full',
  readOnly: 'relative w-full max-w-[480px] cursor-default touch-auto upto-767:max-w-full',
} as const;

const IMAGE = 'pointer-events-none block h-auto w-full';
const MARKER_LAYER = 'pointer-events-none absolute inset-0';

export type PainMapPoint = { x: number; y: number; severity: string };

function markerStyle(point: PainMapPoint): CSSProperties {
  return { '--pm-left': `${point.x * 100}%`, '--pm-top': `${point.y * 100}%` } as CSSProperties;
}

/**
 * Body chart with severity markers. `thumb` is the card preview; `full` is the editor canvas.
 * `onPlace` makes the chart clickable and reports the click as fractions of its width and height; a `full` chart
 * without it is read-only (`--static`: no crosshair).
 */
export function PainMapImage({
  variant,
  points,
  alt,
  onPlace,
}: {
  variant: 'thumb' | 'full';
  points: PainMapPoint[];
  alt: string;
  onPlace?: (x: number, y: number) => void;
}) {
  const thumb = variant === 'thumb';
  const base = thumb ? '/Images/pain_image-thumb' : '/Images/pain_image';
  const readOnly = variant === 'full' && onPlace === undefined;

  function place(event: MouseEvent<HTMLDivElement>) {
    const rect = event.currentTarget.getBoundingClientRect();
    onPlace?.((event.clientX - rect.left) / rect.width, (event.clientY - rect.top) / rect.height);
  }

  return (
    <div className={thumb ? CANVAS.thumb : readOnly ? CANVAS.readOnly : CANVAS.editor} onClick={onPlace ? place : undefined}>
      <picture className="pointer-events-none block w-full">
        <source srcSet={`${base}.avif`} type="image/avif" />
        <source srcSet={`${base}.webp`} type="image/webp" />
        <img
          className={IMAGE}
          src={thumb ? `${base}.webp` : '/Images/pain_image.png'}
          alt={alt}
          width={thumb ? 220 : 1103}
          height={thumb ? 195 : 976}
        />
      </picture>
      <div className={MARKER_LAYER} aria-hidden="true">
        {points.map((point, index) => (
          <span
            key={`${point.x}-${point.y}-${index}`}
            className={cn(MARKER.base, thumb && MARKER.thumb, SEVERITY[point.severity])}
            style={markerStyle(point)}
          />
        ))}
      </div>
    </div>
  );
}

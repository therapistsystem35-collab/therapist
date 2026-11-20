import type { CSSProperties, MouseEvent } from 'react';
import './painMap.css';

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
  const base = variant === 'thumb' ? '/Images/pain_image-thumb' : '/Images/pain_image';
  const part = variant === 'thumb' ? 'pcd-pain-map-thumb' : 'pcd-pain-map-editor';
  const readOnly = variant === 'full' && onPlace === undefined;

  function place(event: MouseEvent<HTMLDivElement>) {
    const rect = event.currentTarget.getBoundingClientRect();
    onPlace?.((event.clientX - rect.left) / rect.width, (event.clientY - rect.top) / rect.height);
  }

  return (
    <div className={readOnly ? 'pcd-pain-map-editor__canvas pcd-pain-map-editor__canvas--static' : `${part}__canvas`} onClick={onPlace ? place : undefined}>
      <picture className="pcd-pain-map-picture">
        <source srcSet={`${base}.avif`} type="image/avif" />
        <source srcSet={`${base}.webp`} type="image/webp" />
        <img
          className={`${part}__image`}
          src={variant === 'thumb' ? `${base}.webp` : '/Images/pain_image.png'}
          alt={alt}
          width={variant === 'thumb' ? 220 : 1103}
          height={variant === 'thumb' ? 195 : 976}
        />
      </picture>
      <div className={`${part}__markers`} aria-hidden="true">
        {points.map((point, index) => (
          <span
            key={`${point.x}-${point.y}-${index}`}
            className={`pcd-pain-map-marker pcd-pain-map-marker--${point.severity}`}
            style={markerStyle(point)}
          />
        ))}
      </div>
    </div>
  );
}

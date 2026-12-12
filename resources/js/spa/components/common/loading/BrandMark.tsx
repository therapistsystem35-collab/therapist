import type { CSSProperties } from 'react';
import { cn } from '@/lib/cn';
import { BRAND_MARK, BRAND_MARK_FRAME, BRAND_MARK_IMAGE } from './loaderClasses';

/**
 * BrandMark — logo "reveal" loader used by the page gate and section overlays (loaderClasses.ts; documents/critical/css-gate.css repeats it for the first paint through the `tl-brand-mark` hooks).
 */
export type BrandMarkSize = 'sm' | 'md' | 'lg' | number | string;

const PRESET_WIDTHS: Record<'sm' | 'md' | 'lg', string> = {
  sm: '5.5rem',
  md: '9rem',
  lg: '13rem',
};

export const BRAND_MARK_LOGO_URL = '/Images/Logo-dashboards.svg';

export function BrandMark({ size = 'lg' }: { size?: BrandMarkSize }) {
  const sizeKey = typeof size === 'string' && size in PRESET_WIDTHS ? (size as 'sm' | 'md' | 'lg') : null;
  const width = sizeKey !== null ? PRESET_WIDTHS[sizeKey] : typeof size === 'number' ? `${size}px` : String(size);

  const style = {
    '--tl-brand-mark-width': width,
    '--tl-brand-mark-src': `url('${BRAND_MARK_LOGO_URL}')`,
  } as CSSProperties;

  return (
    <div className={cn('tl-brand-mark', BRAND_MARK)} style={style} aria-hidden="true">
      <div className={cn('tl-brand-mark__frame', BRAND_MARK_FRAME)}>
        <img
          className={cn('tl-brand-mark__img tl-brand-mark__img--reveal', BRAND_MARK_IMAGE)}
          src={BRAND_MARK_LOGO_URL}
          alt=""
          width={1400}
          height={371}
          decoding="async"
        />
      </div>
    </div>
  );
}

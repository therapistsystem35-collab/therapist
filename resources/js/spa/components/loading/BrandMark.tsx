import type { CSSProperties } from 'react';
import { cn } from '../../lib/cn';

/**
 * BrandMark — React port of resources/views/components/loading/brand-mark.blade.php.
 * Logo "reveal" loader used by the page gate and section overlays (loading.css / page-loader.css).
 */
export type BrandMarkSize = 'sm' | 'md' | 'lg' | number | string;

const PRESET_WIDTHS: Record<'sm' | 'md' | 'lg', string> = {
  sm: '5.5rem',
  md: '9rem',
  lg: '13rem',
};

export const BRAND_MARK_LOGO_URL = '/Images/Logo-dashboards.svg';

export function BrandMark({ size = 'lg', className }: { size?: BrandMarkSize; className?: string }) {
  const sizeKey = typeof size === 'string' && size in PRESET_WIDTHS ? (size as 'sm' | 'md' | 'lg') : null;
  const width = sizeKey !== null ? PRESET_WIDTHS[sizeKey] : typeof size === 'number' ? `${size}px` : String(size);

  const style = {
    '--tl-brand-mark-width': width,
    '--tl-brand-mark-src': `url('${BRAND_MARK_LOGO_URL}')`,
  } as CSSProperties;

  return (
    <div className={cn('tl-brand-mark', sizeKey !== null && `tl-brand-mark--${sizeKey}`, className)} style={style} aria-hidden="true">
      <div className="tl-brand-mark__frame">
        <img
          className="tl-brand-mark__img tl-brand-mark__img--reveal"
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

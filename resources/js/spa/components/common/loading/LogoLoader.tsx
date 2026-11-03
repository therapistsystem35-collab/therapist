import type { CSSProperties } from 'react';
import { cn } from '@/lib/cn';
import '../../../../../../public/css/logo-loader.css';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * LogoLoader — React port of resources/views/components/logo-loader.blade.php.
 * The Blade pushes css/logo-loader.css once (@once); the import above does the same.
 * `srLabel` = the Blade's __('marketing.hero.loading') (pass the translated string on public pages).
 */
const PRESET_WIDTHS: Record<'sm' | 'md' | 'lg', string> = {
  sm: '1.375rem',
  md: '2.75rem',
  lg: '5.5rem',
};

export interface LogoLoaderProps {
  size?: 'sm' | 'md' | 'lg' | number | string;
  overlay?: boolean;
  variant?: 'on-primary';
  srLabel?: string;
}

export function LogoLoader({ size = 'md', overlay = false, variant, srLabel }: LogoLoaderProps) {
  const { t } = useT();
  srLabel ??= t('kit.loading');
  const sizeKey = typeof size === 'string' && size in PRESET_WIDTHS ? (size as 'sm' | 'md' | 'lg') : null;
  const width = sizeKey !== null ? PRESET_WIDTHS[sizeKey] : typeof size === 'number' ? `${size}px` : String(size);
  const logoUrl = '/loadingspinner.png';

  return (
    <div
      className={cn(
        'tl-logo-loader',
        sizeKey !== null && `tl-logo-loader--${sizeKey}`,
        overlay && 'tl-logo-loader--overlay',
        variant === 'on-primary' && 'tl-logo-loader--on-primary',
      )}
      style={{ '--tl-logo-loader-width': width } as CSSProperties}
      role="status"
    >
      <span className="tl-logo-loader__sr-only">{srLabel}</span>
      <div className="tl-logo-loader__frame" aria-hidden="true">
        <img className="tl-logo-loader__img tl-logo-loader__img--base" src={logoUrl} alt="" width={3509} height={2481} decoding="async" />
        <img className="tl-logo-loader__img tl-logo-loader__img--reveal" src={logoUrl} alt="" width={3509} height={2481} decoding="async" />
      </div>
    </div>
  );
}

import './page-loader.css';
import { cn } from '@/lib/cn';
import { BrandMark } from './BrandMark';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * CssGate — the full-page loader (#tl-css-gate).
 * Presentational only: the shell drives `state` (`is-active` / `is-leaving`) on first paint and on
 * route changes.
 *
 * - `contained`: `.tl-page-loader--content` (covers only the content area; geometry via the
 *   --tl-page-loader-top/left/width/height custom properties set by the shell).
 */
export type CssGateState = 'hidden' | 'active' | 'leaving';

export function CssGate({ state = 'hidden', contained = false }: { state?: CssGateState; contained?: boolean }) {
  const { t } = useT();
  return (
    <div
      id="tl-css-gate"
      className={cn(
        'tl-page-loader',
        contained && 'tl-page-loader--content',
        (state === 'active' || state === 'leaving') && 'is-active',
        state === 'leaving' && 'is-leaving',
      )}
      aria-busy={state === 'active' ? 'true' : 'false'}
      aria-live="polite"
      role="status"
    >
      <div className="tl-page-loader__inner">
        <BrandMark size="lg" />
        <span className="tl-page-loader__label">{t('kit.loading_ellipsis')}</span>
      </div>
    </div>
  );
}

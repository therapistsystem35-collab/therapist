import './page-loader.css';
import { cn } from '../../lib/cn';
import { BrandMark } from './BrandMark';

/**
 * CssGate — React port of resources/views/components/loading/css-gate.blade.php (#tl-css-gate).
 * Presentational only: the shell (Phase 1.6) drives `state` on first paint and on route changes,
 * the way public/js/filament/loading-actions.js toggles `is-active` / `is-leaving` today.
 *
 * - `contained`: `.tl-page-loader--content` (covers only the content area; geometry via the
 *   --tl-page-loader-top/left/width/height custom properties set by the shell).
 */
export type CssGateState = 'hidden' | 'active' | 'leaving';

export function CssGate({ state = 'hidden', contained = false }: { state?: CssGateState; contained?: boolean }) {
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
        <span className="tl-page-loader__label">Loading…</span>
      </div>
    </div>
  );
}

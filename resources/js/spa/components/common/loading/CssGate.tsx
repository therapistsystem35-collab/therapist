import { cn } from '@/lib/cn';
import { GATE } from './loaderClasses';
import { LoaderBody } from './LoaderBody';

/**
 * CssGate — the full-page loader (#tl-css-gate).
 * Presentational only: the shell drives `state` (`is-active` / `is-leaving`) on first paint and on
 * route changes. `tl-page-loader` is the hook the critical css-gate.css styles for the very first paint.
 */
export type CssGateState = 'hidden' | 'active' | 'leaving';

export function CssGate({ state = 'hidden' }: { state?: CssGateState }) {
  return (
    <div
      id="tl-css-gate"
      className={cn('tl-page-loader', GATE, (state === 'active' || state === 'leaving') && 'is-active', state === 'leaving' && 'is-leaving')}
      aria-busy={state === 'active' ? 'true' : 'false'}
      aria-live="polite"
      role="status"
    >
      <LoaderBody />
    </div>
  );
}

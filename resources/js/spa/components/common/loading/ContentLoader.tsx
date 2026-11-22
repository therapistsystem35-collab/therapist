import './page-loader.css';
import { useEffect, useRef, useState } from 'react';
import { useIsFetching } from '@tanstack/react-query';
import { useLocation, useNavigation } from 'react-router-dom';
import { cn } from '@/lib/cn';
import { BrandMark } from './BrandMark';
import { useT } from '@/lib/i18n/I18nProvider';

type LoaderState = 'hidden' | 'active' | 'leaving';

const SHOW_DELAY_MS = 140;
const FAST_RESOLVE_MS = 160;
const FADE_MS = 180;
/** New page queries start in effects after the route commits; wait this long before calling it settled. */
const SETTLE_MS = 60;
const MAX_PENDING_MS = 10000;

function reducedMotion(): boolean {
  try {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  } catch {
    return false;
  }
}

/**
 * Brand loader over the shell body while a panel **page** change loads its data (pathname).
 * Query-string updates on the same page (session pick, filters, tabs) are not navigation — they must
 * not flash this spinner. The parent must be `position: relative`. Cached pages settle before the
 * show delay, so they never flash it.
 */
export function ContentLoader() {
  const { t } = useT();
  const state = useRouteLoaderState();

  return (
    <div
      className={cn(
        'tl-page-loader tl-page-loader--inline',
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

function useRouteLoaderState(): LoaderState {
  const location = useLocation();
  const fetching = useIsFetching();
  // Lazy routes: the location only changes once the page chunk has loaded.
  const navigating = useNavigation().state !== 'idle';
  const [pending, setPending] = useState(false);
  const [state, setState] = useState<LoaderState>('hidden');
  const [wasNavigating, setWasNavigating] = useState(false);
  const firstRoute = useRef(true);
  const shownAt = useRef(0);

  if (navigating !== wasNavigating) {
    setWasNavigating(navigating);
    if (navigating) setPending(true);
  }

  useEffect(() => {
    if (firstRoute.current) {
      firstRoute.current = false;
      return;
    }
    setPending(true);
    // Search-only changes (session_id, filters, tab) stay on the same page — no brand loader.
  }, [location.pathname]);

  useEffect(() => {
    if (!pending) return undefined;
    const cap = window.setTimeout(() => setPending(false), MAX_PENDING_MS);
    return () => window.clearTimeout(cap);
  }, [pending]);

  useEffect(() => {
    if (!pending || navigating || fetching > 0) return undefined;
    const timer = window.setTimeout(() => setPending(false), SETTLE_MS);
    return () => window.clearTimeout(timer);
  }, [pending, navigating, fetching]);

  useEffect(() => {
    if (pending) {
      const timer = window.setTimeout(() => {
        shownAt.current = Date.now();
        setState('active');
      }, SHOW_DELAY_MS);
      return () => window.clearTimeout(timer);
    }

    if (shownAt.current === 0) {
      setState('hidden');
      return undefined;
    }

    const visibleFor = Date.now() - shownAt.current;
    shownAt.current = 0;

    if (visibleFor < FAST_RESOLVE_MS || reducedMotion()) {
      setState('hidden');
      return undefined;
    }

    setState('leaving');
    const timer = window.setTimeout(() => setState('hidden'), FADE_MS);
    return () => window.clearTimeout(timer);
  }, [pending]);

  return state;
}

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useLocation, useNavigation } from 'react-router-dom';
import { CssGate, type CssGateState } from '../../components/loading/CssGate';
import { Toaster } from '../../components/toast/Toaster';
import { useMe } from '../../lib/auth/useMe';
import { RequirePanel } from '../../lib/auth/guards';
import { useShellRealtime } from '../../lib/realtime/useRealtime';
import { bootRum, notifyRumNavigation } from '../../lib/rum';
import { documentTitle, PageMetaProvider, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import { useShell } from '../../lib/shell/useShell';
import type { ShellData } from '../../lib/shell/types';
import type { Panel } from '../../lib/spaConfig';

/**
 * What every panel shell does around its markup (today spread over render hooks + loading-actions.js):
 *  - RequirePanel guard, shell data, page meta (title/breadcrumbs) for header + <title>
 *  - #tl-css-gate: full-screen on first paint until the shell is ready (html.tl-css-pending → removed), then the
 *    contained route-change loader over `.{panel}-laralcn-shell__body` (show after 140 ms, fade 180 ms,
 *    no fade when it resolved within 160 ms) — same timings as public/js/filament/loading-actions.js
 *  - realtime (inbox toast, badge, export auto-download, presence), web-vitals RUM, toasts
 */
const NAV_SHOW_DELAY_MS = 140;
const FAST_RESOLVE_MS = 160;
const FADE_MS = 180;

export function ShellFrame({ panel, brand, children }: { panel: Panel; brand: string; children: (shell: ShellData) => ReactNode }) {
  return (
    <RequirePanel panel={panel}>
      <PageMetaProvider>
        <ShellFrameInner panel={panel} brand={brand}>
          {children}
        </ShellFrameInner>
      </PageMetaProvider>
    </RequirePanel>
  );
}

function reducedMotion(): boolean {
  try {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  } catch {
    return false;
  }
}

function ShellFrameInner({ panel, brand, children }: { panel: Panel; brand: string; children: (shell: ShellData) => ReactNode }) {
  const { data: shell } = useShell(panel);
  const { data: me } = useMe();
  const meta = useCurrentPageMeta();
  const location = useLocation();
  const navigation = useNavigation();
  const gate = useRouteGate(panel, navigation.state !== 'idle');
  const firstLocation = useRef(true);

  useShellRealtime(panel, me?.inbox_channel);

  useEffect(() => {
    document.title = documentTitle(meta.title, brand);
  }, [meta.title, brand]);

  // First paint done: drop the FOUC curtain set by css-gate-critical.
  useEffect(() => {
    if (shell) {
      document.documentElement.classList.remove('tl-css-pending');
      bootRum(panel);
    }
  }, [shell, panel]);

  useEffect(() => {
    if (firstLocation.current) {
      firstLocation.current = false;
      return;
    }
    notifyRumNavigation(location.pathname);
  }, [location.pathname]);

  if (!shell) {
    return <CssGate state="active" />;
  }

  return (
    <>
      <CssGate state={gate.state} contained={gate.contained} />
      {children(shell)}
      <Toaster />
    </>
  );
}

/** Route-change loader with the loading-actions.js timings, contained to the shell body. */
function useRouteGate(panel: Panel, navigating: boolean): { state: CssGateState; contained: boolean } {
  const [state, setState] = useState<CssGateState>('hidden');
  const shownAt = useRef(0);

  useEffect(() => {
    if (navigating) {
      const timer = window.setTimeout(() => {
        syncGateGeometry(panel);
        shownAt.current = Date.now();
        setState('active');
      }, NAV_SHOW_DELAY_MS);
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
  }, [navigating, panel]);

  return { state, contained: state !== 'hidden' };
}

/** syncGateToContent(): cover only `.{panel}-laralcn-shell__body` (CSS vars read by page-loader.css). */
function syncGateGeometry(panel: Panel): void {
  const gate = document.getElementById('tl-css-gate');
  const host = document.querySelector<HTMLElement>(`.${panel}-laralcn-shell__body`);
  if (!gate || !host) {
    return;
  }
  const rect = host.getBoundingClientRect();
  gate.style.setProperty('--tl-page-loader-top', `${Math.max(0, rect.top)}px`);
  gate.style.setProperty('--tl-page-loader-left', `${Math.max(0, rect.left)}px`);
  gate.style.setProperty('--tl-page-loader-width', `${Math.max(0, rect.width)}px`);
  gate.style.setProperty('--tl-page-loader-height', `${Math.max(0, rect.height)}px`);
}

import { useEffect, useRef, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { CssGate } from '@/components/common/loading/CssGate';
import { Toaster } from '@/components/common/Toaster';
import { useMe } from '../../lib/auth/useMe';
import { RequirePanel } from '../../lib/auth/guards';
import { useShellRealtime } from '../../lib/realtime/useRealtime';
import { bootRum, notifyRumNavigation } from '../../lib/rum';
import { documentTitle, PageMetaProvider, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import { useShell } from '../../lib/api/shared/shell';
import type { ShellData } from '../../lib/shell/types';
import type { Panel } from '../../lib/spaConfig';

/**
 * What every panel shell does around its markup (today spread over render hooks + loading-actions.js):
 *  - RequirePanel guard, shell data, page meta (title/breadcrumbs) for header + <title>
 *  - #tl-css-gate: full-screen on first paint only, until the shell is ready (html.tl-css-pending → removed).
 *    Route changes use ContentLoader inside AppShell, over the shell body only.
 *  - realtime (inbox toast, badge, export auto-download, presence), web-vitals RUM, toasts
 */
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

function ShellFrameInner({ panel, brand, children }: { panel: Panel; brand: string; children: (shell: ShellData) => ReactNode }) {
  const { data: shell, isError: shellFailed, isFetching: shellFetching, refetch: refetchShell } = useShell(panel);
  const { data: me } = useMe();
  const meta = useCurrentPageMeta();
  const location = useLocation();
  const firstLocation = useRef(true);

  useShellRealtime(panel, me?.inbox_channel);

  useEffect(() => {
    document.title = documentTitle(meta.title, brand);
  }, [meta.title, brand]);

  // First paint done (or failed): drop the FOUC curtain set by css-gate-critical.
  useEffect(() => {
    if (shell || shellFailed) {
      document.documentElement.classList.remove('tl-css-pending');
    }
    if (shell) {
      bootRum(panel);
    }
  }, [shell, shellFailed, panel]);

  useEffect(() => {
    if (firstLocation.current) {
      firstLocation.current = false;
      return;
    }
    notifyRumNavigation(location.pathname);
  }, [location.pathname]);

  if (!shell) {
    return shellFailed ? (
      <>
        <CssGate state="hidden" />
        <ErrorState fullPage onRetry={() => void refetchShell()} retrying={shellFetching} />
      </>
    ) : (
      <CssGate state="active" />
    );
  }

  return (
    <>
      <CssGate state="hidden" />
      {children(shell)}
      <Toaster />
    </>
  );
}

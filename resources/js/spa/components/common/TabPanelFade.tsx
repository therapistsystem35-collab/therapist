import { useEffect, useRef, useState, type ReactNode } from 'react';

const LEAVE_MS = 160;

type Phase = 'idle' | 'leaving' | 'entering';

const PHASE: Record<Phase, string> = {
  idle: 'translate-y-0 opacity-100 transition-[opacity,transform] duration-[220ms] ease-[ease]',
  leaving: '-translate-y-1.5 opacity-0 transition-[opacity,transform] duration-[160ms] ease-[ease]',
  entering: 'translate-y-2.5 opacity-0 transition-none',
};

function prefersReducedMotion(): boolean {
  return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * The panel under a view switch (the income statement's tabs): when `viewKey` changes, the old panel fades out and slides up
 * 6px over 0.16s, then the new one fades in and slides up from 10px over 0.22s. With reduced motion the panels swap at once.
 * The children of the current view stay live.
 */
export function TabPanelFade({ viewKey, children }: { viewKey: string; children: ReactNode }) {
  const [shown, setShown] = useState({ key: viewKey, node: children });
  const [phase, setPhase] = useState<Phase>('idle');
  const latest = useRef(children);
  latest.current = children;

  useEffect(() => {
    if (viewKey === shown.key) {
      return undefined;
    }
    if (prefersReducedMotion()) {
      setShown({ key: viewKey, node: latest.current });
      return undefined;
    }
    setPhase('leaving');
    const swap = setTimeout(() => {
      setShown({ key: viewKey, node: latest.current });
      setPhase('entering');
    }, LEAVE_MS);
    return () => clearTimeout(swap);
    // `shown.key` is read, not a trigger: only a new view starts the swap.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [viewKey]);

  useEffect(() => {
    if (phase !== 'entering') {
      return undefined;
    }
    const frame = requestAnimationFrame(() => requestAnimationFrame(() => setPhase('idle')));
    return () => cancelAnimationFrame(frame);
  }, [phase]);

  return (
    <div data-slot="tab-panel-fade" data-phase={phase} className={`min-w-0 motion-reduce:transition-none ${PHASE[phase]}`}>
      {viewKey === shown.key ? children : shown.node}
    </div>
  );
}

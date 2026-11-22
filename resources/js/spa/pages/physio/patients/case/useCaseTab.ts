import { useCallback, useEffect } from 'react';
import { useLocation, useSearchParams } from 'react-router-dom';

export const CASE_TABS = ['overview', 'sessions', 'exam', 'assessments', 'background', 'files'] as const;

export type CaseTab = (typeof CASE_TABS)[number];

/** Old anchors and the tab they now open. */
const HASH_TABS: Record<string, CaseTab> = {
  '#patient-case-sessions': 'sessions',
  '#case-info-section': 'overview',
  '#discharge-summary-card': 'overview',
  '#case-referral-assessment': 'assessments',
};

const isCaseTab = (value: string | null): value is CaseTab => value !== null && (CASE_TABS as readonly string[]).includes(value);

/** The tab and whether it came from a legacy signal that the URL should be rewritten to carry. */
function resolve(params: URLSearchParams, hash: string): { tab: CaseTab; legacy: boolean } {
  const tab = params.get('tab');
  if (isCaseTab(tab)) return { tab, legacy: false };
  if (params.get('section') === 'files') return { tab: 'files', legacy: true };
  const fromHash = HASH_TABS[hash];
  if (fromHash !== undefined) return { tab: fromHash, legacy: true };
  if ((params.get('session_id') ?? '') !== '') return { tab: 'sessions', legacy: false };
  if (params.get('action') === 'assign') return { tab: 'assessments', legacy: true };
  return { tab: 'overview', legacy: false };
}

/** The active tab for a URL: `tab`, then `section=files`, a legacy hash, `session_id`, `action=assign`, else overview. */
export function resolveCaseTab(params: URLSearchParams, hash = ''): CaseTab {
  return resolve(params, hash).tab;
}

type Place = { pathname: string; search: string; hash: string };

/**
 * Whether going from `current` to `next` changes what the case page shows: another page or case, another tab, or
 * another (or no) open session. The page's unsaved-changes blocker asks only then; a rewrite that keeps all of them
 * (the legacy `action` / hash clean-up) goes through.
 */
export function leavesCaseView(current: Place, next: Place): boolean {
  if (current.pathname !== next.pathname) return true;
  const from = new URLSearchParams(current.search);
  const to = new URLSearchParams(next.search);
  const same = (name: string) => (from.get(name) ?? '') === (to.get(name) ?? '');

  return !same('patient_id') || !same('case_id') || !same('session_id') || resolveCaseTab(from, current.hash) !== resolveCaseTab(to, next.hash);
}

export interface CaseTabState {
  tab: CaseTab;
  /** The open session's id from `?session_id=`, or '' when none. */
  sessionId: string;
  /** Switches tab (one history entry). Leaving Sessions drops `session_id`. */
  setTab: (id: CaseTab) => void;
  /**
   * Opens the Sessions tab on that session, or on the bare list for null: one history entry, or with `replace` none
   * (the latest session picked for a bare list from 1280px, and previous / next below 1280px).
   */
  openSession: (id: string | null, options?: { replace?: boolean }) => void;
}

/**
 * Keeps the case tab in the URL. The tab is derived from the URL on every render, so back, forward and
 * refresh just work. Legacy `action`, `section` and hash signals are rewritten once, in a single replace.
 */
export function useCaseTab(): CaseTabState {
  const [params, setParams] = useSearchParams();
  const { hash } = useLocation();
  const { tab, legacy } = resolve(params, hash);
  const rawTab = params.get('tab');
  const dirty = params.has('action') || params.has('section') || hash in HASH_TABS || (rawTab !== null && !isCaseTab(rawTab));

  useEffect(() => {
    if (!dirty) return;
    const next = new URLSearchParams(params);
    next.delete('action');
    next.delete('section');
    if (legacy || (rawTab !== null && !isCaseTab(rawTab))) next.set('tab', tab);
    setParams(next, { replace: true });
  }, [dirty, legacy, tab, rawTab, params, setParams]);

  const setTab = useCallback(
    (id: CaseTab) => {
      const next = new URLSearchParams(params);
      next.set('tab', id);
      if (id !== 'sessions') next.delete('session_id');
      setParams(next);
    },
    [params, setParams],
  );

  const openSession = useCallback(
    (id: string | null, options?: { replace?: boolean }) => {
      const next = new URLSearchParams(params);
      next.set('tab', 'sessions');
      if (id === null || id === '') next.delete('session_id');
      else next.set('session_id', id);
      setParams(next, { replace: options?.replace === true });
    },
    [params, setParams],
  );

  return { tab, sessionId: params.get('session_id') ?? '', setTab, openSession };
}

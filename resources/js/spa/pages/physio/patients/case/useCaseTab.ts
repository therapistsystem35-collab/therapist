import { useCallback, useEffect } from 'react';
import { useLocation, useSearchParams } from 'react-router-dom';

export const CASE_TABS = ['overview', 'sessions', 'progress', 'assessments', 'background', 'isncsci', 'icf', 'files'] as const;

export type CaseTab = (typeof CASE_TABS)[number];

/** The tab Customize layout cannot switch off, so the rail is never empty (CaseTabLayout::HIDEABLE is the rest). */
export const ALWAYS_SHOWN_TAB: CaseTab = 'overview';

/**
 * The tabs the rail shows: every tab but the switched-off ones. The open tab always stays, so a link or an in-page
 * jump to a switched-off tab (a session link, "See progress") still lands on it; Overview always stays.
 */
export function visibleCaseTabs<T extends { id: string }>(tabs: readonly T[], hidden: readonly string[], active: CaseTab): T[] {
  return tabs.filter((tab) => tab.id === active || tab.id === ALWAYS_SHOWN_TAB || !hidden.includes(tab.id));
}

/** Old anchors and the tab they now open. */
const HASH_TABS: Record<string, CaseTab> = {
  '#patient-case-sessions': 'sessions',
  '#case-info-section': 'overview',
  '#discharge-summary-card': 'overview',
  '#case-referral-assessment': 'assessments',
};

/** Removed tabs and the tab that replaced them. */
const LEGACY_TABS: Record<string, CaseTab> = { exam: 'assessments' };

const isCaseTab = (value: string | null): value is CaseTab => value !== null && (CASE_TABS as readonly string[]).includes(value);

/** The tab and whether it came from a legacy signal that the URL should be rewritten to carry. */
function resolve(params: URLSearchParams, hash: string): { tab: CaseTab; legacy: boolean } {
  const tab = params.get('tab');
  if (isCaseTab(tab)) return { tab, legacy: false };
  if (tab !== null && LEGACY_TABS[tab] !== undefined) return { tab: LEGACY_TABS[tab], legacy: true };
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

  return !same('patient_id') || !same('case_id') || !same('session_id') || !same('compare') || resolveCaseTab(from, current.hash) !== resolveCaseTab(to, next.hash);
}

export interface CaseTabState {
  tab: CaseTab;
  /** The open session's id from `?session_id=`, or '' when none. */
  sessionId: string;
  /** The two session ids of `?compare=a,b` (as in the URL), or null. */
  compare: [string, string] | null;
  /** Opens the compare view for two sessions (one history entry), or with null returns to the list. */
  openCompare: (ids: [string, string] | null, options?: { replace?: boolean }) => void;
  /** Switches tab (one history entry). Leaving Sessions drops `session_id` and `compare`. */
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
/** The ids of a `compare` value; null unless it holds exactly two different ids. */
export function parseCompare(value: string | null): [string, string] | null {
  const ids = (value ?? '').split(',').map((id) => id.trim());
  return ids.length === 2 && ids[0] !== '' && ids[1] !== '' && ids[0] !== ids[1] ? [ids[0], ids[1]] : null;
}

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
      next.delete('compare');
      if (id !== 'sessions') next.delete('session_id');
      setParams(next);
    },
    [params, setParams],
  );

  const openSession = useCallback(
    (id: string | null, options?: { replace?: boolean }) => {
      const next = new URLSearchParams(params);
      next.set('tab', 'sessions');
      next.delete('compare');
      if (id === null || id === '') next.delete('session_id');
      else next.set('session_id', id);
      setParams(next, { replace: options?.replace === true });
    },
    [params, setParams],
  );

  const openCompare = useCallback(
    (ids: [string, string] | null, options?: { replace?: boolean }) => {
      const next = new URLSearchParams(params);
      next.set('tab', 'sessions');
      next.delete('session_id');
      if (ids === null) next.delete('compare');
      else next.set('compare', ids.join(','));
      setParams(next, { replace: options?.replace === true });
    },
    [params, setParams],
  );

  return { tab, sessionId: params.get('session_id') ?? '', compare: tab === 'sessions' ? parseCompare(params.get('compare')) : null, setTab, openSession, openCompare };
}

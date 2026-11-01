import { useCallback, useState } from 'react';

/**
 * Physio UI preferences — port of public/js/filament/physio-ui-prefs.js (window.theralinkPhysioUiPrefs).
 * Same keys and storage, so therapists keep their remembered layout when they move to the React pages:
 *   localStorage booleans 'true' | 'false' under theralink.physio.*
 *   cookies physio_calendar_view (day|week|month), physio_default_period (weekly|monthly|yearly), 1 year, SameSite=Lax
 */
export const PHYSIO_UI_PREF_KEYS = {
  infoOpen: 'theralink.physio.patientProfile.infoOpen',
  casesOpen: 'theralink.physio.patientProfile.casesOpen',
  caseDetailDischargeOpen: 'theralink.physio.caseDetail.dischargeOpen',
  caseDetailReferralOpen: 'theralink.physio.caseDetail.referralOpen',
  caseDetailSessionsOpen: 'theralink.physio.caseDetail.sessionsOpen',
  caseDetailActiveTab: 'theralink.physio.caseDetail.activeTab',
  caseDetailTemplatesOpen: 'theralink.physio.caseDetail.templatesOpen',
  caseDetailDocumentsOpen: 'theralink.physio.caseDetail.documentsOpen',
  caseDetailShowReferral: 'theralink.physio.caseDetail.showReferral',
  caseDetailShowPainProgression: 'theralink.physio.caseDetail.showPainProgression',
  sessionPanelInfoOpen: 'theralink.physio.sessionPanel.infoOpen',
  sessionPanelExercisesOpen: 'theralink.physio.sessionPanel.exercisesOpen',
  sessionPanelShowTreatment: 'theralink.physio.sessionPanel.showTreatment',
  sessionPanelShowExercises: 'theralink.physio.sessionPanel.showExercises',
  sessionPanelShowTemplates: 'theralink.physio.sessionPanel.showTemplates',
  calendarView: 'physio_calendar_view',
  defaultPeriod: 'physio_default_period',
} as const;

export const CALENDAR_VIEWS = ['day', 'week', 'month'] as const;
export const PERIODS = ['weekly', 'monthly', 'yearly'] as const;

/** Dispatched when case-detail layout visibility toggles change (same event name as today). */
export const LAYOUT_CHANGED_EVENT = 'theralink-case-layout-changed';

const COOKIE_MAX_AGE_SECONDS = 60 * 60 * 24 * 365;

export function getBool(key: string, defaultValue: boolean): boolean {
  try {
    const stored = window.localStorage.getItem(key);
    if (stored === 'true') return true;
    if (stored === 'false') return false;
  } catch {
    // private mode / blocked storage
  }
  return defaultValue === true;
}

export function setBool(key: string, value: boolean): void {
  try {
    window.localStorage.setItem(key, value ? 'true' : 'false');
  } catch {
    // private mode / blocked storage
  }
}

export function getCookie(name: string): string | null {
  const part = `;${document.cookie || ''}`
    .split(';')
    .map((entry) => entry.trim())
    .find((entry) => entry.startsWith(`${name}=`));
  return part ? decodeURIComponent(part.slice(name.length + 1)) : null;
}

export function setCookie(name: string, value: string): void {
  document.cookie = `${name}=${encodeURIComponent(String(value))}; path=/; max-age=${COOKIE_MAX_AGE_SECONDS}; SameSite=Lax`;
}

export function getAllowed<T extends string>(name: string, allowed: readonly T[], defaultValue: T): T {
  const value = getCookie(name);
  return value !== null && (allowed as readonly string[]).includes(value) ? (value as T) : defaultValue;
}

/** Boolean UI pref backed by localStorage (same key + 'true'/'false' encoding as today). */
export function useUiPref(key: string, defaultValue: boolean): [boolean, (value: boolean) => void] {
  const [value, setValue] = useState(() => getBool(key, defaultValue));
  const update = useCallback(
    (next: boolean) => {
      setBool(key, next);
      setValue(next);
    },
    [key],
  );
  return [value, update];
}

/** Cookie-backed choice (calendar view, default period). */
export function useCookiePref<T extends string>(name: string, allowed: readonly T[], defaultValue: T): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(() => getAllowed(name, allowed, defaultValue));
  const update = useCallback(
    (next: T) => {
      setCookie(name, next);
      setValue(next);
    },
    [name],
  );
  return [value, update];
}

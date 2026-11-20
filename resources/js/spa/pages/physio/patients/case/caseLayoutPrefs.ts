/**
 * The session panel's section choices (Filament window.theralinkPhysioUiPrefs): one 'true' / 'false' localStorage entry
 * each, with the same keys as production so a therapist's choices carry over, and the `theralink-case-layout-changed`
 * event (production's) that updates an open panel. Read by session/useSessionLayout.ts.
 */
export type CaseLayout = {
  showTreatment: boolean;
  showExercises: boolean;
  showTemplates: boolean;
};

const KEYS: Record<keyof CaseLayout, string> = {
  showTreatment: 'theralink.physio.sessionPanel.showTreatment',
  showExercises: 'theralink.physio.sessionPanel.showExercises',
  showTemplates: 'theralink.physio.sessionPanel.showTemplates',
};

export const LAYOUT_CHANGED_EVENT = 'theralink-case-layout-changed';

function read(key: string): boolean {
  try {
    return window.localStorage.getItem(key) !== 'false';
  } catch {
    return true;
  }
}

export function readLayout(): CaseLayout {
  return {
    showTreatment: read(KEYS.showTreatment),
    showExercises: read(KEYS.showExercises),
    showTemplates: read(KEYS.showTemplates),
  };
}

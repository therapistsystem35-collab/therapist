import { useState } from 'react';

/**
 * "Page layout" (Filament window.theralinkPhysioUiPrefs): which sections the case page shows, one 'true' / 'false'
 * localStorage entry each, with the same keys as production so a therapist's choices carry over. Overview and Sessions
 * are always visible. The Treatment, Exercises and Templates keys belong to the session body; a change is also
 * broadcast as `theralink-case-layout-changed` (production's event) for the session panel.
 */
export type CaseLayout = {
  showReferral: boolean;
  showPainProgression: boolean;
  showTreatment: boolean;
  showExercises: boolean;
  showTemplates: boolean;
};

const KEYS: Record<keyof CaseLayout, string> = {
  showReferral: 'theralink.physio.caseDetail.showReferral',
  showPainProgression: 'theralink.physio.caseDetail.showPainProgression',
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
    showReferral: read(KEYS.showReferral),
    showPainProgression: read(KEYS.showPainProgression),
    showTreatment: read(KEYS.showTreatment),
    showExercises: read(KEYS.showExercises),
    showTemplates: read(KEYS.showTemplates),
  };
}

export function useCaseLayoutPrefs(): [CaseLayout, (patch: Partial<CaseLayout>) => void] {
  const [layout, setLayout] = useState<CaseLayout>(readLayout);

  const update = (patch: Partial<CaseLayout>) => {
    const next = { ...layout, ...patch };
    setLayout(next);
    try {
      for (const name of Object.keys(patch) as Array<keyof CaseLayout>) {
        window.localStorage.setItem(KEYS[name], next[name] ? 'true' : 'false');
      }
    } catch {
      // private mode / blocked storage: the choice lasts until the page closes
    }
    window.dispatchEvent(new CustomEvent(LAYOUT_CHANGED_EVENT, { detail: next }));
  };

  return [layout, update];
}

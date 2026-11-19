import { useEffect, useState } from 'react';
import { LAYOUT_CHANGED_EVENT, readLayout, type CaseLayout } from '../caseLayoutPrefs';

export type SessionLayout = Pick<CaseLayout, 'showTreatment' | 'showExercises' | 'showTemplates'>;

function readSessionLayout(): SessionLayout {
  const { showTreatment, showExercises, showTemplates } = readLayout();

  return { showTreatment, showExercises, showTemplates };
}

/**
 * Which session sections the "Page layout" choices show (Filament: the sessionPanel.show* localStorage keys and the
 * `theralink-case-layout-changed` event). Read on mount; the event's detail replaces it, and a bad detail is ignored.
 */
export function useSessionLayout(): SessionLayout {
  const [layout, setLayout] = useState<SessionLayout>(readSessionLayout);

  useEffect(() => {
    const onChanged = (event: Event) => {
      const detail = (event as CustomEvent<Partial<CaseLayout> | null>).detail;
      if (detail === null || typeof detail !== 'object') {
        setLayout(readSessionLayout());
        return;
      }
      setLayout((current) => ({
        showTreatment: typeof detail.showTreatment === 'boolean' ? detail.showTreatment : current.showTreatment,
        showExercises: typeof detail.showExercises === 'boolean' ? detail.showExercises : current.showExercises,
        showTemplates: typeof detail.showTemplates === 'boolean' ? detail.showTemplates : current.showTemplates,
      }));
    };
    window.addEventListener(LAYOUT_CHANGED_EVENT, onChanged);

    return () => window.removeEventListener(LAYOUT_CHANGED_EVENT, onChanged);
  }, []);

  return layout;
}

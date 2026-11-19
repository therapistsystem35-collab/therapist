import type { ReactNode } from 'react';
import { FormModal } from '@/components/common/modal/FormModal';
import { usePhysioExercises, type PhysioExerciseFilters } from '@/lib/api/physio/exercises';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import {
  ExerciseFormFields,
  blankExerciseForm,
  physioFormTarget,
  useCreateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from '@/pages/shared/exercises/ExerciseFormFields';

const BASE: PhysioExerciseFilters = { q: '', library_source: 'all', body_area: '', target_muscle: '', difficulty: '', active_status: 'active', sort: 'name' };

/**
 * Create exercise (the Filament create modal): the library's own create form, so the new exercise lands in
 * the picker. Returns what opens it and the modal to render.
 */
export function useCreateExerciseModal(enabled: boolean): { open: () => void; ready: boolean; modal: ReactNode } {
  const list = usePhysioExercises(BASE, enabled);
  const catalog = list.data?.pages[0]?.catalog;
  const create = useFormModal<ExerciseFormValues, ExerciseFormValues, unknown, ExerciseFormTarget>(useCreateExercise('physio'), {
    empty: () => blankExerciseForm(),
    variables: (values) => values,
  });

  const open = () => {
    if (catalog === undefined) {
      return;
    }
    const target = physioFormTarget(null, catalog);
    create.openWith(blankExerciseForm(target.notSpecified), target);
  };

  const modal = (
    <FormModal
      title={t('physio.exercises.create_exercise')}
      subtitle={t('physio.exercises.create_and_organize_exercises_for_your_therapist_library')}
      dialogId="session-create-new"
      size="lg"
      busyLabel={t('physio.exercises.saving')}
      submitLabel={t('physio.exercises.create_exercise')}
      {...create.modal}
    >
      {create.target ? (
        <ExerciseFormFields panel="physio" idPrefix="session-new" mode="create" fields={create.fields} target={create.target} errors={create.errors} onChange={create.set} />
      ) : null}
    </FormModal>
  );

  return { open, ready: catalog !== undefined, modal };
}

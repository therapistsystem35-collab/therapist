import { Field } from '@/components/common/Field';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { standardDose, useAddSessionExercise } from '@/lib/api/physio/caseSession';
import { ExerciseDoseFields } from './ExerciseDoseFields';
import { ExercisePicker } from './ExercisePicker';
import { panelText } from './sessionFormat';
import { useOpenFields } from './useOpenFields';

const FORM_ID = 'session-dose-form';

/** Add exercise (the Filament add session exercise modal): an exercise from the library and its dose, or a new one through Create exercise. */
export function AddExerciseModal({
  patientId,
  caseId,
  sessionId,
  open,
  onClose,
  onCreate,
  createDisabled = false,
}: {
  patientId: string;
  caseId: string;
  sessionId: string;
  open: boolean;
  onClose: () => void;
  /** Opens Create exercise instead; the picker offers it next to the search and when nothing matches. */
  onCreate?: () => void;
  createDisabled?: boolean;
}) {
  const add = useAddSessionExercise(patientId, caseId, sessionId);
  const { fields, set } = useOpenFields(open, () => ({ exerciseId: '', exerciseName: '', dose: standardDose() }));
  const errors = add.fieldErrors;
  const close = () => {
    add.reset();
    onClose();
  };

  return (
    <FormModal
      title={panelText('add_exercise_title')}
      subtitle={panelText('add_exercise_subtitle')}
      dialogId="session-add-exercise"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={close}
      busy={add.isPending}
      formId={FORM_ID}
      submitLabel={panelText('add_exercise_title')}
      busyLabel={panelText('adding')}
    >
      <PhysioModalForm id={FORM_ID} pending={add.isPending} onSubmit={() => add.mutate({ exerciseId: fields.exerciseId, dose: fields.dose }, { onSuccess: onClose })}>
        <ModalSection label={panelText('section_exercise_details')} labelId="session-dose-section">
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="session-dose-pick" label={panelText('field_exercise')} required error={errors.exerciseForm_exercise_id}>
                <ExercisePicker
                  id="session-dose-pick"
                  value={fields.exerciseId}
                  valueLabel={fields.exerciseName}
                  invalid={Boolean(errors.exerciseForm_exercise_id)}
                  onCreate={onCreate}
                  createDisabled={createDisabled}
                  onChange={(exercise) => set({
                    exerciseId: exercise.id,
                    exerciseName: exercise.name,
                    // Keep any dose the therapist already typed; only fill equipment from the library when still blank.
                    dose: {
                      ...fields.dose,
                      equipment: fields.dose.equipment.trim() === '' ? exercise.equipment : fields.dose.equipment,
                    },
                  })}
                />
              </Field>
            </ModalFieldCell>
            <ExerciseDoseFields idPrefix="session-dose" dose={fields.dose} errors={errors} onChange={(patch) => set({ dose: { ...fields.dose, ...patch } })} />
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

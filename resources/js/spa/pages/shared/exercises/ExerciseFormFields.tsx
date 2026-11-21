import { Checkbox } from '@/components/common/Checkbox';
import { Text } from '@/components/common/Text';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Grid } from '@/components/common/layout/layout';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import {
  useCreateAdminExercise,
  useUpdateAdminExercise,
  type AdminExerciseFields,
  type AdminExerciseOptions,
} from '@/lib/api/admin/exercises';
import {
  useCreatePhysioExercise,
  useUpdatePhysioExercise,
  type PhysioExerciseCatalog,
  type PhysioExerciseFields,
} from '@/lib/api/physio/exercises';
import {
  isAdminExercise,
  type ExerciseChoiceOptions,
  type ExerciseDetail,
  type ExerciseLegacyChoices,
  type ExercisePanel,
} from '@/lib/api/shared/exercises';
import type { LabeledOption } from '@/lib/api/types';
import type { FormMutation } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { ExerciseDetailFields, NOT_SPECIFIED, blankExerciseDetails } from './ExerciseDetailFields';

const ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp';

/** The exercise form of either panel: admin adds the owner and library flags, physio the attachments of a new exercise. */
export type ExerciseFormValues = AdminExerciseFields & { files: File[] };

/** What the open form edits: the exercise (null for a new one) and its pickers. */
export type ExerciseFormTarget = {
  id: string | null;
  choices: ExerciseChoiceOptions;
  legacy: ExerciseLegacyChoices;
  notSpecified: string;
  therapists: LabeledOption[];
};

export const blankExerciseForm = (notSpecified = NOT_SPECIFIED): ExerciseFormValues => ({
  ...blankExerciseDetails(notSpecified),
  creater_type: 'me',
  creater_therapist_id: '',
  creater_other_label: '',
  is_active: true,
  is_default: true,
  files: [],
});

export const exerciseFormValues = (edit: AdminExerciseFields | PhysioExerciseFields): ExerciseFormValues => ({ ...blankExerciseForm(), ...edit, files: [] });

export const adminFormTarget = (id: string | null, options: AdminExerciseOptions): ExerciseFormTarget => ({
  id,
  choices: { body_areas: options.body_areas, target_muscles: options.target_muscles, difficulties: options.difficulties },
  legacy: {},
  notSpecified: options.not_specified,
  therapists: options.therapists,
});

export const physioFormTarget = (id: string | null, catalog: PhysioExerciseCatalog, legacy: ExerciseLegacyChoices = {}): ExerciseFormTarget => ({
  id,
  choices: { body_areas: catalog.body_areas, target_muscles: catalog.target_muscles, difficulties: catalog.difficulties },
  legacy,
  notSpecified: catalog.not_specified,
  therapists: [],
});

/** The edit form of a loaded exercise of either panel. */
export const exerciseFormTarget = (id: string, detail: ExerciseDetail): ExerciseFormTarget => (isAdminExercise(detail)
  ? adminFormTarget(id, detail.options)
  : physioFormTarget(id, detail.catalog, detail.legacy));

const physioFields = (values: ExerciseFormValues): PhysioExerciseFields => ({
  name: values.name,
  desc: values.desc,
  instructions: values.instructions,
  video_url: values.video_url,
  target_munscle: values.target_munscle,
  body_area: values.body_area,
  difficulety_klevel: values.difficulety_klevel,
  equipment_needed: values.equipment_needed,
  is_active: values.is_active,
});

const adminFields = (values: ExerciseFormValues): AdminExerciseFields => ({
  ...physioFields(values),
  creater_type: values.creater_type,
  creater_therapist_id: values.creater_therapist_id,
  creater_other_label: values.creater_other_label,
  is_default: values.is_default,
});

/** Creates an exercise in the panel's library (for `useFormModal`). */
export function useCreateExercise(panel: ExercisePanel): FormMutation<ExerciseFormValues, unknown> {
  const admin = useCreateAdminExercise();
  const physio = useCreatePhysioExercise();

  return panel === 'admin'
    ? { mutate: (values, options) => admin.mutate(adminFields(values), options), reset: admin.reset, isPending: admin.isPending, fieldErrors: admin.fieldErrors }
    : { mutate: (values, options) => physio.mutate({ ...physioFields(values), files: values.files }, options), reset: physio.reset, isPending: physio.isPending, fieldErrors: physio.fieldErrors };
}

/** Saves an exercise of the panel's library (for `useFormModal`). */
export function useUpdateExercise(panel: ExercisePanel): FormMutation<{ id: string; values: ExerciseFormValues }, unknown> {
  const admin = useUpdateAdminExercise();
  const physio = useUpdatePhysioExercise();

  return panel === 'admin'
    ? { mutate: ({ id, values }, options) => admin.mutate({ ...adminFields(values), id }, options), reset: admin.reset, isPending: admin.isPending, fieldErrors: admin.fieldErrors }
    : { mutate: ({ id, values }, options) => physio.mutate({ ...physioFields(values), id }, options), reset: physio.reset, isPending: physio.isPending, fieldErrors: physio.fieldErrors };
}

/** The body of the create / edit exercise modal of either panel. */
export function ExerciseFormFields({
  panel,
  idPrefix,
  mode,
  fields,
  target,
  errors,
  onChange,
}: {
  panel: ExercisePanel;
  idPrefix: string;
  mode: 'create' | 'edit';
  fields: ExerciseFormValues;
  target: ExerciseFormTarget;
  errors: Record<string, string>;
  onChange: (patch: Partial<ExerciseFormValues>) => void;
}) {
  return (
    <div className="flex flex-col gap-4">
      <ExerciseDetailFields
        idPrefix={idPrefix}
        fields={fields}
        options={target.choices}
        legacy={target.legacy}
        notSpecified={target.notSpecified}
        admin={panel === 'admin'}
        errors={errors}
        onChange={onChange}
      />
      {panel === 'admin'
        ? <AdminOwnerFields idPrefix={idPrefix} mode={mode} fields={fields} therapists={target.therapists} errors={errors} onChange={onChange} />
        : <PhysioStatusFields idPrefix={idPrefix} mode={mode} fields={fields} errors={errors} onChange={onChange} />}
    </div>
  );
}

type SectionProps = {
  idPrefix: string;
  mode: 'create' | 'edit';
  fields: ExerciseFormValues;
  errors: Record<string, string>;
  onChange: (patch: Partial<ExerciseFormValues>) => void;
};

function AdminOwnerFields({ idPrefix, mode, fields, therapists, errors, onChange }: SectionProps & { therapists: ExerciseFormTarget['therapists'] }) {
  return (
    <>
      <div className="flex flex-col gap-3">
        <h3>{t('admin.exercise_form.creater_owner')}</h3>
        <RadioGroup
          name={`${idPrefix}-creater`}
          value={fields.creater_type}
          options={[
            { value: 'me', label: t('admin.exercise_form.me') },
            { value: 'therapist', label: t('admin.exercise_form.therapist') },
            ...(mode === 'edit' && fields.creater_other_label !== ''
              ? [{ value: 'other', label: t('admin.exercise_form.keep_current_link_creater_other_label', { creater_other_label: fields.creater_other_label }) }]
              : []),
          ]}
          onChange={(value) => {
            if (value === 'me') onChange({ creater_type: 'me', is_default: true, creater_therapist_id: '' });
            else if (value === 'therapist') onChange({ creater_type: 'therapist', is_default: false });
            else onChange({ creater_type: 'other' });
          }}
        />
        {errors.creater_type ? <Text>{errors.creater_type}</Text> : null}
        {fields.creater_type === 'therapist' ? (
          <Field id={`${idPrefix}-clinician`} label={t('admin.exercise_form.therapist')} error={errors.creater_therapist_user_id} hint={therapists.length === 0 ? t('admin.exercise_form.no_therapist_accounts_found_add_a_therapist_user') : undefined}>
            <Select id={`${idPrefix}-clinician`} required value={fields.creater_therapist_id} onChange={(event) => onChange({ creater_therapist_id: event.target.value })}>
              <option value="">{t('admin.exercise_form.select_a_therapist')}</option>
              {therapists.map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
            </Select>
          </Field>
        ) : null}
      </div>

      <div className="flex flex-col gap-2">
        <h3>{t('admin.exercise_form.visibility_and_library')}</h3>
        <Checkbox label={t('admin.exercise_form.active')} checked={fields.is_active} onCheckedChange={(checked) => onChange({ is_active: checked })} />
        <Text>{t('admin.exercise_form.active_hint')}</Text>
        <Text>{t('admin.exercise_form.default_library')}{fields.is_default ? t('admin.exercise_form.yes') : t('admin.exercise_form.no')}{t('admin.exercise_form.auto_on_for_you_off_for_therapist')}</Text>
      </div>
    </>
  );
}

function PhysioStatusFields({ idPrefix, mode, fields, errors, onChange }: SectionProps) {
  const fileError = errors.documents ?? Object.entries(errors).find(([key]) => key.startsWith('documents.'))?.[1];

  return (
    <Grid>
      {mode === 'create' ? (
        <Field id={`${idPrefix}-files`} label={t('physio.exercise_form.attachments')} error={fileError} full>
          <Input
            id={`${idPrefix}-files`}
            type="file"
            accept={ACCEPT}
            multiple
            invalid={fileError !== undefined}
            onChange={(event) => onChange({ files: Array.from(event.target.files ?? []) })}
          />
        </Field>
      ) : null}
      <Field label={t('physio.exercise_form.status')}>
        <Checkbox
          id={`${idPrefix}-active`}
          checked={fields.is_active}
          onCheckedChange={(checked) => onChange({ is_active: checked })}
          label={fields.is_active ? t('physio.exercise_form.active') : t('physio.exercise_form.inactive')}
        />
      </Field>
    </Grid>
  );
}

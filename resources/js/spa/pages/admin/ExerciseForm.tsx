import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { t } from '@/lib/i18n/t';
import {
  ExerciseDetailFields,
  NOT_SPECIFIED,
  blankExerciseDetails,
  valueOptions,
  type ExerciseDetailValues,
} from '../shared/exercises/ExerciseDetailFields';

export type ExerciseOptions = {
  therapists: Array<{ id: string; label: string }>;
  body_areas: string[];
  difficulties: string[];
  target_muscles: string[];
  not_specified: string;
};

export type ExerciseFields = ExerciseDetailValues & {
  creater_type: string;
  creater_therapist_id: string;
  creater_other_label: string;
  is_active: boolean;
  is_default: boolean;
};

export const blankExerciseFields = (notSpecified = NOT_SPECIFIED): ExerciseFields => ({
  ...blankExerciseDetails(notSpecified),
  creater_type: 'me',
  creater_therapist_id: '',
  creater_other_label: '',
  is_active: true,
  is_default: true,
});

export function ExerciseForm({
  idPrefix,
  fields,
  options,
  errors,
  mode,
  onChange,
}: {
  idPrefix: string;
  fields: ExerciseFields;
  options: ExerciseOptions;
  errors: Record<string, string>;
  mode: 'create' | 'edit';
  onChange: (next: ExerciseFields) => void;
}) {
  const set = (patch: Partial<ExerciseFields>) => onChange({ ...fields, ...patch });

  return (
    <div className="flex flex-col gap-4">
      <ExerciseDetailFields
        idPrefix={idPrefix}
        fields={fields}
        options={{ body_areas: valueOptions(options.body_areas), target_muscles: valueOptions(options.target_muscles), difficulties: valueOptions(options.difficulties) }}
        errors={errors}
        notSpecified={options.not_specified}
        onChange={onChange}
      />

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
            if (value === 'me') set({ creater_type: 'me', is_default: true, creater_therapist_id: '' });
            else if (value === 'therapist') set({ creater_type: 'therapist', is_default: false });
            else set({ creater_type: 'other' });
          }}
        />
        {errors.creater_type ? <p>{errors.creater_type}</p> : null}
        {fields.creater_type === 'therapist' ? (
          <Field id={`${idPrefix}-clinician`} label={t('admin.exercise_form.therapist')} error={errors.creater_therapist_user_id} hint={options.therapists.length === 0 ? t('admin.exercise_form.no_therapist_accounts_found_add_a_therapist_user') : undefined}>
            <Select id={`${idPrefix}-clinician`} required value={fields.creater_therapist_id} onChange={(event) => set({ creater_therapist_id: event.target.value })}>
              <option value="">{t('admin.exercise_form.select_a_therapist')}</option>
              {options.therapists.map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
            </Select>
          </Field>
        ) : null}
      </div>

      <div className="flex flex-col gap-2">
        <h3>{t('admin.exercise_form.visibility_and_library')}</h3>
        <Checkbox label={t('admin.exercise_form.active')} checked={fields.is_active} onCheckedChange={(checked) => set({ is_active: checked })} />
        <p>{t('admin.exercise_form.default_library')}{fields.is_default ? t('admin.exercise_form.yes') : t('admin.exercise_form.no')}{t('admin.exercise_form.auto_on_for_you_off_for_therapist')}</p>
      </div>
    </div>
  );
}

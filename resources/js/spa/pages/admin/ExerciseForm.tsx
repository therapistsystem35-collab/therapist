import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';

export type ExerciseOptions = {
  therapists: Array<{ id: string; label: string }>;
  body_areas: string[];
  difficulties: string[];
  target_muscles: string[];
  not_specified: string;
};

export type ExerciseFields = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
  creater_type: string;
  creater_therapist_id: string;
  creater_other_label: string;
  is_active: boolean;
  is_default: boolean;
};

export const blankExerciseFields = (notSpecified = 'Not specified'): ExerciseFields => ({
  name: '',
  desc: '',
  instructions: '',
  video_url: '',
  target_munscle: notSpecified,
  body_area: notSpecified,
  difficulety_klevel: notSpecified,
  equipment_needed: '',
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
  const choice = (key: 'target_munscle' | 'body_area' | 'difficulety_klevel', values: string[]) => (
    <Select id={`${idPrefix}-${key}`} invalid={errors[key] !== undefined} value={fields[key]} onChange={(event) => set({ [key]: event.target.value })}>
      <option value={options.not_specified}>{t('admin.exercise_form.not_specified')}</option>
      {values.map((value) => <option key={value} value={value}>{value}</option>)}
    </Select>
  );

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-col gap-3">
        <h3>{t('admin.exercise_form.exercise_details')}</h3>
        <Field id={`${idPrefix}-name`} label={t('admin.exercise_form.name')} required error={errors.name}>
          <Input id={`${idPrefix}-name`} invalid={errors.name !== undefined} value={fields.name} required maxLength={255} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-desc`} label={t('admin.exercise_form.description')} error={errors.desc}>
          <Textarea id={`${idPrefix}-desc`} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-instructions`} label={t('admin.exercise_form.instructions')}>
          <Textarea id={`${idPrefix}-instructions`} rows={3} value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-video`} label={t('admin.exercise_form.video_url')} error={errors.video_url}>
          <Input id={`${idPrefix}-video`} type="url" placeholder={t('admin.exercise_form.https')} value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
        </Field>
        <div className="grid gap-3 md:grid-cols-2">
          <Field id={`${idPrefix}-target_munscle`} label={t('admin.exercise_form.target_muscle')}>
            {choice('target_munscle', options.target_muscles)}
          </Field>
          <Field id={`${idPrefix}-body_area`} label={t('admin.exercise_form.body_area')}>
            {choice('body_area', options.body_areas)}
          </Field>
          <Field id={`${idPrefix}-difficulety_klevel`} label={t('admin.exercise_form.difficulty_level')}>
            {choice('difficulety_klevel', options.difficulties)}
          </Field>
          <Field id={`${idPrefix}-equipment`} label={t('admin.exercise_form.equipment')}>
            <Input id={`${idPrefix}-equipment`} value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
          </Field>
        </div>
      </div>

      <div className="flex flex-col gap-3">
        <h3>{t('admin.exercise_form.creater_owner')}</h3>
        <RadioGroup
          name={`${idPrefix}-creater`}
          value={fields.creater_type}
          options={[
            { value: 'me', label: 'Me' },
            { value: 'therapist', label: 'Therapist' },
            ...(mode === 'edit' && fields.creater_other_label !== ''
              ? [{ value: 'other', label: `Keep current link (${fields.creater_other_label})` }]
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
          <Field id={`${idPrefix}-clinician`} label={t('admin.exercise_form.therapist')} error={errors.creater_therapist_user_id} hint={options.therapists.length === 0 ? 'No therapist accounts found. Add a therapist user first.' : undefined}>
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
        <p>{t('admin.exercise_form.default_library')}{fields.is_default ? 'Yes' : 'No'}{t('admin.exercise_form.auto_on_for_you_off_for_therapist')}</p>
      </div>
    </div>
  );
}

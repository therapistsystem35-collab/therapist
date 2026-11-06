import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Grid } from '@/components/common/layout/layout';
import { t } from '@/lib/i18n/t';

/** The exercise fields admin and physio edit alike; field names are the API's (and its 422 keys). */
export type ExerciseDetailValues = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
};

export type ExerciseOption = { value: string; label: string };

export type ExerciseChoiceOptions = { body_areas: ExerciseOption[]; target_muscles: ExerciseOption[]; difficulties: ExerciseOption[] };

type ChoiceKey = 'target_munscle' | 'body_area' | 'difficulety_klevel';

export const NOT_SPECIFIED = 'Not specified';

export const blankExerciseDetails = (notSpecified = NOT_SPECIFIED): ExerciseDetailValues => ({
  name: '',
  desc: '',
  instructions: '',
  video_url: '',
  target_munscle: notSpecified,
  body_area: notSpecified,
  difficulety_klevel: notSpecified,
  equipment_needed: '',
});

/** A plain list of stored values as select options. */
export const valueOptions = (values: string[]): ExerciseOption[] => values.map((value) => ({ value, label: value }));

/**
 * The details section of the admin and physio exercise forms. `legacy` keeps a stored value that
 * is no longer in the catalog selectable; `notSpecified` is the value of the empty choice.
 */
export function ExerciseDetailFields<F extends ExerciseDetailValues>({
  idPrefix,
  fields,
  options,
  errors,
  onChange,
  legacy = {},
  notSpecified = NOT_SPECIFIED,
}: {
  idPrefix: string;
  fields: F;
  options: ExerciseChoiceOptions;
  errors: Record<string, string>;
  onChange: (next: F) => void;
  legacy?: Partial<Record<ChoiceKey, string>>;
  notSpecified?: string;
}) {
  const set = (patch: Partial<ExerciseDetailValues>) => onChange({ ...fields, ...patch });
  const choice = (name: ChoiceKey, values: ExerciseOption[]) => (
    <Select id={`${idPrefix}-${name}`} value={fields[name]} invalid={errors[name] !== undefined} onChange={(event) => set({ [name]: event.target.value })}>
      <option value={notSpecified}>{t('portal.pages_shared_exercises_exercise_detail_fields.not_specified')}</option>
      {values.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
      {legacy[name] ? <option value={legacy[name]}>{legacy[name]}</option> : null}
    </Select>
  );

  return (
    <>
      <Text weight="semibold">{t('portal.pages_shared_exercises_exercise_detail_fields.exercise_details')}</Text>
      <Grid>
        <Field id={`${idPrefix}-name`} label={t('portal.pages_shared_exercises_exercise_detail_fields.name')} required error={errors.name} full>
          <Input id={`${idPrefix}-name`} type="text" maxLength={255} required placeholder={t('portal.pages_shared_exercises_exercise_detail_fields.exercise_name')} autoComplete="off" invalid={errors.name !== undefined} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-desc`} label={t('portal.pages_shared_exercises_exercise_detail_fields.description')} error={errors.desc} full>
          <Textarea id={`${idPrefix}-desc`} rows={3} maxLength={5000} placeholder={t('portal.pages_shared_exercises_exercise_detail_fields.short_description')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-target_munscle`} label={t('portal.pages_shared_exercises_exercise_detail_fields.target_muscle')} error={errors.target_munscle}>
          {choice('target_munscle', options.target_muscles)}
        </Field>
        <Field id={`${idPrefix}-equipment`} label={t('portal.pages_shared_exercises_exercise_detail_fields.equipment')} error={errors.equipment_needed}>
          <Input id={`${idPrefix}-equipment`} type="text" maxLength={255} placeholder={t('portal.pages_shared_exercises_exercise_detail_fields.equipment_example')} value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-body_area`} label={t('portal.pages_shared_exercises_exercise_detail_fields.body_area')} error={errors.body_area}>
          {choice('body_area', options.body_areas)}
        </Field>
        <Field id={`${idPrefix}-difficulety_klevel`} label={t('portal.pages_shared_exercises_exercise_detail_fields.difficulty')} error={errors.difficulety_klevel}>
          {choice('difficulety_klevel', options.difficulties)}
        </Field>
        <Field id={`${idPrefix}-instructions`} label={t('portal.pages_shared_exercises_exercise_detail_fields.instructions')} error={errors.instructions} full>
          <Textarea id={`${idPrefix}-instructions`} rows={3} maxLength={65000} placeholder={t('portal.pages_shared_exercises_exercise_detail_fields.therapist_instructions')} value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-video_url`} label={t('portal.pages_shared_exercises_exercise_detail_fields.video_url')} error={errors.video_url} full>
          <Input id={`${idPrefix}-video_url`} type="url" maxLength={2048} placeholder={t('portal.pages_shared_exercises_exercise_detail_fields.https')} value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
        </Field>
      </Grid>
    </>
  );
}

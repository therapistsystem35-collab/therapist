import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Grid } from '@/components/common/layout/layout';
import type {
  ExerciseChoiceKey,
  ExerciseChoiceOptions,
  ExerciseDetailValues,
  ExerciseLegacyChoices,
  ExerciseOption,
} from '@/lib/api/shared/exercises';
import { levelOptions } from '@/components/common/exercises/levelText';
import { t } from '@/lib/i18n/t';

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

/**
 * The details section of the admin and physio exercise forms. `legacy` keeps a stored value that
 * is no longer in the catalog selectable; `notSpecified` is the value of the empty choice. `admin` lays the
 * fields out like the Filament admin form (field order, labels and hints); physio keeps its own.
 */
export function ExerciseDetailFields<F extends ExerciseDetailValues>({
  idPrefix,
  fields,
  options,
  errors,
  onChange,
  legacy = {},
  notSpecified = NOT_SPECIFIED,
  admin = false,
}: {
  idPrefix: string;
  fields: F;
  options: ExerciseChoiceOptions;
  errors: Record<string, string>;
  onChange: (next: F) => void;
  legacy?: ExerciseLegacyChoices;
  notSpecified?: string;
  admin?: boolean;
}) {
  const set = (patch: Partial<ExerciseDetailValues>) => onChange({ ...fields, ...patch });
  const copy = (key: string) => t(`portal.pages_shared_exercises_exercise_detail_fields.${key}`);
  const adminCopy = (key: string) => t(`admin.exercise_form.${key}`);
  const pick = (adminKey: string, portalKey = adminKey) => (admin ? adminCopy(adminKey) : copy(portalKey));
  const choice = (name: ExerciseChoiceKey, values: ExerciseOption[]) => (
    <Select id={`${idPrefix}-${name}`} value={fields[name]} invalid={errors[name] !== undefined} onChange={(event) => set({ [name]: event.target.value })}>
      <option value={notSpecified}>{pick('not_specified')}</option>
      {values.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
      {legacy[name] ? <option value={legacy[name]}>{legacy[name]}</option> : null}
    </Select>
  );

  const name = (
    <Field id={`${idPrefix}-name`} label={pick('name')} hint={admin ? adminCopy('name_hint') : undefined} required error={errors.name} full>
      <Input id={`${idPrefix}-name`} type="text" maxLength={255} required placeholder={admin ? undefined : copy('exercise_name')} autoComplete="off" invalid={errors.name !== undefined} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
    </Field>
  );
  const desc = (
    <Field id={`${idPrefix}-desc`} label={pick('description')} hint={admin ? adminCopy('desc_hint') : undefined} error={errors.desc} full>
      <Textarea id={`${idPrefix}-desc`} rows={3} maxLength={5000} placeholder={admin ? undefined : copy('short_description')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
    </Field>
  );
  const muscle = (
    <Field id={`${idPrefix}-target_munscle`} label={pick('target_muscle')} error={errors.target_munscle}>
      {choice('target_munscle', options.target_muscles)}
    </Field>
  );
  const equipment = (
    <Field id={`${idPrefix}-equipment`} label={pick('equipment_needed', 'equipment')} hint={admin ? adminCopy('equipment_hint') : undefined} error={errors.equipment_needed} full={admin}>
      <Input id={`${idPrefix}-equipment`} type="text" maxLength={255} placeholder={admin ? undefined : copy('equipment_example')} value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
    </Field>
  );
  const bodyArea = (
    <Field id={`${idPrefix}-body_area`} label={pick('body_area')} error={errors.body_area}>
      {choice('body_area', options.body_areas)}
    </Field>
  );
  const difficulty = (
    <Field id={`${idPrefix}-difficulety_klevel`} label={pick('difficulty_level', 'difficulty')} error={errors.difficulety_klevel}>
      {choice('difficulety_klevel', admin ? options.difficulties : levelOptions(options.difficulties))}
    </Field>
  );
  const instructions = (
    <Field id={`${idPrefix}-instructions`} label={pick('instructions')} hint={admin ? adminCopy('instructions_hint') : undefined} error={errors.instructions} full>
      <Textarea id={`${idPrefix}-instructions`} rows={admin ? 5 : 3} maxLength={65000} placeholder={admin ? undefined : copy('therapist_instructions')} value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
    </Field>
  );
  const video = (
    <Field id={`${idPrefix}-video_url`} label={pick('video_url')} hint={admin ? adminCopy('video_hint') : undefined} error={errors.video_url} full>
      <Input id={`${idPrefix}-video_url`} type="url" maxLength={2048} placeholder={pick('video_placeholder', 'https')} value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
    </Field>
  );

  return (
    <>
      <Text weight="semibold">{pick('exercise_details')}</Text>
      <Grid>
        {admin ? <>{name}{desc}{instructions}{video}{muscle}{bodyArea}{difficulty}{equipment}</> : <>{name}{desc}{muscle}{equipment}{bodyArea}{difficulty}{instructions}{video}</>}
      </Grid>
    </>
  );
}

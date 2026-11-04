import { Textarea } from '@/components/common/Textarea';
import { Checkbox } from '@/components/common/Checkbox';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Text } from '@/components/common/Text';
import { Cluster, Grid } from '@/components/common/layout/layout';
import type { FormEvent } from 'react';
import { FormModal } from '@/components/common/modal/FormModal';
import { t } from '@/lib/i18n/t';

export type ExerciseOption = { value: string; label: string };
export type ExerciseFields = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
  is_active: boolean;
};

export const blankExerciseFields = (): ExerciseFields => ({
  name: '',
  desc: '',
  instructions: '',
  video_url: '',
  target_munscle: 'Not specified',
  body_area: 'Not specified',
  difficulety_klevel: 'Not specified',
  equipment_needed: '',
  is_active: true,
});

type Props = {
  idPrefix: string;
  fields: ExerciseFields;
  onChange: (fields: ExerciseFields) => void;
  options: { body_areas: ExerciseOption[]; target_muscles: ExerciseOption[]; difficulties: ExerciseOption[] };
  legacy?: Partial<Record<'target_munscle' | 'body_area' | 'difficulety_klevel', string>>;
  errors: Record<string, string>;
  busy: boolean;
  title: string;
  subtitle: string;
  dialogId: string;
  open: boolean;
  onClose: () => void;
  onSubmit: (files: File[]) => void;
  submitLabel: string;
  busyLabel: string;
  withFiles?: boolean;
};

export function ExerciseFormModal({ idPrefix, fields, onChange, options, legacy = {}, errors, busy, title, subtitle, dialogId, open, onClose, onSubmit, submitLabel, busyLabel, withFiles = false }: Props) {
  const set = (patch: Partial<ExerciseFields>) => onChange({ ...fields, ...patch });
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (busy || !event.currentTarget.reportValidity()) return;
    const input = event.currentTarget.querySelector<HTMLInputElement>('input[type=file]');
    onSubmit(input?.files ? Array.from(input.files) : []);
  };

  return (
    <FormModal title={title} subtitle={subtitle} dialogId={dialogId} open={open} locked={busy} onClose={onClose} size="wide">
      <form onSubmit={submit}>
        <fieldset disabled={busy}>
          <Text weight="semibold">{t('physio.exercise_form.exercise_details')}</Text>
          <Grid>
            <Field id={`${idPrefix}-name`} label={t('physio.exercise_form.name')} required error={errors.name} full>
              <Input id={`${idPrefix}-name`} type="text" maxLength={255} required placeholder={t('physio.exercise_form.exercise_name')} autoComplete="off" value={fields.name} onChange={(event) => set({ name: event.target.value })} />
            </Field>
            <Field id={`${idPrefix}-desc`} label={t('physio.exercise_form.description')} error={errors.desc} full>
              <Textarea id={`${idPrefix}-desc`} rows={3} maxLength={5000} placeholder={t('physio.exercise_form.short_description')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
            </Field>
            <Field id={`${idPrefix}-target`} label={t('physio.exercise_form.target_muscle')} error={errors.target_munscle}>
              <ChoiceSelect id={`${idPrefix}-target`} value={fields.target_munscle} legacy={legacy.target_munscle} options={options.target_muscles} onChange={(value) => set({ target_munscle: value })} />
            </Field>
            <Field id={`${idPrefix}-equipment`} label={t('physio.exercise_form.equipment')} error={errors.equipment_needed}>
              <Input id={`${idPrefix}-equipment`} type="text" maxLength={255} placeholder={t('physio.exercise_form.e_g_resistance_band')} value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
            </Field>
            <Field id={`${idPrefix}-body`} label={t('physio.exercise_form.body_area')} error={errors.body_area}>
              <ChoiceSelect id={`${idPrefix}-body`} value={fields.body_area} legacy={legacy.body_area} options={options.body_areas} onChange={(value) => set({ body_area: value })} />
            </Field>
            <Field id={`${idPrefix}-difficulty`} label={t('physio.exercise_form.difficulty')} error={errors.difficulety_klevel}>
              <ChoiceSelect id={`${idPrefix}-difficulty`} value={fields.difficulety_klevel} legacy={legacy.difficulety_klevel} options={options.difficulties} onChange={(value) => set({ difficulety_klevel: value })} />
            </Field>
            <Field id={`${idPrefix}-instructions`} label={t('physio.exercise_form.instructions')} error={errors.instructions} full>
              <Textarea id={`${idPrefix}-instructions`} rows={3} maxLength={65000} placeholder={t('physio.exercise_form.therapist_instructions')} value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
            </Field>
            <Field id={`${idPrefix}-video-url`} label={t('physio.exercise_form.video_url')} error={errors.video_url} full>
              <Input id={`${idPrefix}-video-url`} type="url" maxLength={2048} placeholder={t('physio.exercise_form.https')} value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
            </Field>
            {withFiles && (
              <Field id={`${idPrefix}-files`} label={t('physio.exercise_form.attachments')} full>
                <Input id={`${idPrefix}-files`} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" multiple />
              </Field>
            )}
            <Field label={t('physio.exercise_form.status')}>
              <Checkbox id={`${idPrefix}-active`} checked={fields.is_active} onCheckedChange={(checked) => set({ is_active: checked })} label={fields.is_active ? 'Active' : 'Inactive'} />
            </Field>
          </Grid>
        </fieldset>
        <Cluster>
          <Button variant="secondary" type="button" disabled={busy} onClick={onClose}>{t('physio.exercise_form.cancel')}</Button>
          <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel={busyLabel}>{submitLabel}</Button>
        </Cluster>
      </form>
    </FormModal>
  );
}

function ChoiceSelect({ id, value, legacy, options, onChange, invalid, 'aria-describedby': describedBy }: { id: string; value: string; legacy?: string; options: ExerciseOption[]; onChange: (value: string) => void; invalid?: boolean; 'aria-describedby'?: string }) {
  return (
    <Select id={id} value={value} invalid={invalid} aria-describedby={describedBy} onChange={(event) => onChange(event.target.value)}>
      <option value="Not specified">{t('physio.exercise_form.not_specified')}</option>
      {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
      {legacy && <option value={legacy}>{legacy}</option>}
    </Select>
  );
}
